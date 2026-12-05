<?php

use App\Models\{Classroom, Content, ContentPosition, Course, Module, ModuleContent, PdfNotesContent, User};
use Livewire\Livewire;

function seedPdfResumeLesson(array $pdfs = [[]]): array
{
    $owner = User::factory()->create();
    $student = User::factory()->create();

    $classroom = Classroom::create(['title' => 'Class P', 'admin_id' => $owner->id]);
    $classroom->users()->attach($student->id);
    $course = Course::create(['title' => 'Course P', 'slug' => 'course-pdf', 'created_by' => $owner->id]);
    $classroom->courses()->attach($course->id);

    $module = Module::create(['course_id' => $course->id, 'title' => 'M1', 'slug' => 'm1', 'sort_order' => 1]);
    $moduleContent = ModuleContent::create(['module_id' => $module->id, 'label' => 'Reading', 'sort_order' => 1]);

    $contents = collect($pdfs)->map(function (array $attributes, int $index) use ($moduleContent) {
        $pdf = new PdfNotesContent();
        $pdf->name = 'Handout ' . $index;
        $pdf->file_url = 'http://localhost/storage/uploads/handout' . $index . '.pdf';
        $pdf->start_position = $attributes['start_position'] ?? null;
        $pdf->end_position = $attributes['end_position'] ?? null;
        $pdf->save();

        $content = Content::create(['contentable_type' => PdfNotesContent::class, 'contentable_id' => $pdf->id]);
        $moduleContent->contents()->attach($content->id, ['sort_order' => $index + 1]);

        return $content;
    });

    return compact('owner', 'student', 'moduleContent', 'contents');
}

it('saves the page a reader is on in a PDF', function () {
    ['student' => $student, 'contents' => $contents] = seedPdfResumeLesson();

    $this->actingAs($student)->postJson(route('content.position', $contents[0]->id), ['position' => 4.35, 'total' => 12])
        ->assertNoContent();

    expect(ContentPosition::positionFor($student, $contents[0]))->toBe(4.35);
});

it('reopens the PDF at the saved page for that reader only', function () {
    ['student' => $student, 'owner' => $owner, 'moduleContent' => $moduleContent, 'contents' => $contents] = seedPdfResumeLesson();

    ContentPosition::create(['user_id' => $student->id, 'content_id' => $contents[0]->id, 'position' => 4.35, 'total' => 12]);

    $this->actingAs($student)->get(route('content.show', $moduleContent->id))
        ->assertOk()
        ->assertSee('\u0022resumeAt\u0022:4.35', false)
        ->assertSee('Picked up at page', false);

    $this->actingAs($owner)->get(route('content.show', $moduleContent->id))
        ->assertOk()
        ->assertSee('\u0022resumeAt\u0022:null', false);
});

it('opens at the top when the reader had barely started or reached the end', function (float $position, array $pdf) {
    ['student' => $student, 'contents' => $contents, 'moduleContent' => $moduleContent] = seedPdfResumeLesson([$pdf]);

    ContentPosition::create(['user_id' => $student->id, 'content_id' => $contents[0]->id, 'position' => $position, 'total' => 12]);

    Livewire::actingAs($student)->test('content-show', ['moduleContent' => $moduleContent->id])
        ->assertSet('pdfResumePoint', null);
})->with([
    'top of page one' => [1.05, []],
    'bottom of the last page' => [12.9, []],
    'top of a page range' => [3.1, ['start_position' => 3, 'end_position' => 6]],
    'end of a page range' => [6.9, ['start_position' => 3, 'end_position' => 6]],
]);

it('resumes only the most recently read PDF when a lesson has several', function () {
    ['student' => $student, 'contents' => $contents, 'moduleContent' => $moduleContent] = seedPdfResumeLesson([[], []]);

    ContentPosition::create(['user_id' => $student->id, 'content_id' => $contents[0]->id, 'position' => 3.5, 'total' => 12, 'updated_at' => now()->subHour()]);
    ContentPosition::create(['user_id' => $student->id, 'content_id' => $contents[1]->id, 'position' => 7.2, 'total' => 12]);

    Livewire::actingAs($student)->test('content-show', ['moduleContent' => $moduleContent->id])
        ->assertSet('pdfResumePoint', ['content_id' => $contents[1]->id, 'position' => 7.2]);
});
