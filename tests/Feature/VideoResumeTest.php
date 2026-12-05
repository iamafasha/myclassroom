<?php

use App\Models\{Classroom, Content, Course, Module, ModuleContent, NoteContent, User, VideoContent, ContentPosition};

function seedResumeLesson(array $video = []): array
{
    $owner = User::factory()->create();
    $student = User::factory()->create();
    $outsider = User::factory()->create();

    $classroom = Classroom::create(['title' => 'Class R', 'admin_id' => $owner->id]);
    $classroom->users()->attach($student->id);
    $course = Course::create(['title' => 'Course R', 'slug' => 'course-r', 'created_by' => $owner->id]);
    $classroom->courses()->attach($course->id);

    $module = Module::create(['course_id' => $course->id, 'title' => 'M1', 'slug' => 'm1', 'sort_order' => 1]);
    $moduleContent = ModuleContent::create(['module_id' => $module->id, 'label' => 'Lesson', 'sort_order' => 1]);

    $videoContent = new VideoContent();
    $videoContent->file_url = $video['file_url'] ?? 'http://localhost/storage/uploads/clip.mp4';
    $videoContent->name = 'Lecture';
    $videoContent->start_time = $video['start_time'] ?? null;
    $videoContent->end_time = $video['end_time'] ?? null;
    $videoContent->save();

    $content = Content::create(['contentable_type' => VideoContent::class, 'contentable_id' => $videoContent->id]);
    $moduleContent->contents()->attach($content->id, ['sort_order' => 1]);

    return compact('owner', 'student', 'outsider', 'moduleContent', 'content');
}

it('saves each viewers own position in a video', function () {
    ['owner' => $owner, 'student' => $student, 'content' => $content] = seedResumeLesson();

    $this->actingAs($student)->postJson(route('content.position', $content->id), ['position' => 125.5, 'total' => 900])
        ->assertNoContent();
    $this->actingAs($student)->postJson(route('content.position', $content->id), ['position' => 200, 'total' => 900])
        ->assertNoContent();

    expect(ContentPosition::positionFor($student, $content))->toBe(200.0)
        ->and(ContentPosition::positionFor($owner, $content))->toBeNull()
        ->and(ContentPosition::count())->toBe(1);
});

it('refuses to save a position for someone outside the course', function () {
    ['outsider' => $outsider, 'content' => $content] = seedResumeLesson();

    $this->actingAs($outsider)->postJson(route('content.position', $content->id), ['position' => 60])
        ->assertForbidden();

    expect(ContentPosition::count())->toBe(0);
});

it('only saves positions for video and PDF blocks', function () {
    ['owner' => $owner, 'moduleContent' => $moduleContent] = seedResumeLesson();

    $note = new NoteContent();
    $note->content = 'Text';
    $note->save();
    $noteContent = Content::create(['contentable_type' => NoteContent::class, 'contentable_id' => $note->id]);
    $moduleContent->contents()->attach($noteContent->id, ['sort_order' => 2]);

    $this->actingAs($owner)->postJson(route('content.position', $noteContent->id), ['position' => 60])
        ->assertNotFound();
});

it('rejects a nonsense position', function () {
    ['student' => $student, 'content' => $content] = seedResumeLesson();

    $this->actingAs($student)->postJson(route('content.position', $content->id), ['position' => -3])
        ->assertUnprocessable();
});

it('resumes the video where the viewer stopped', function () {
    ['student' => $student, 'owner' => $owner, 'moduleContent' => $moduleContent, 'content' => $content] = seedResumeLesson();

    ContentPosition::create(['user_id' => $student->id, 'content_id' => $content->id, 'position' => 462, 'total' => 900]);

    $this->actingAs($student)->get(route('content.show', $moduleContent->id))
        ->assertOk()
        ->assertSee('const resumeAt = 462;', false)
        ->assertSee('Resuming at', false)
        ->assertSee('blocks\/' . $content->id . '\/position', false);

    // Someone else's position never carries over.
    $this->actingAs($owner)->get(route('content.show', $moduleContent->id))
        ->assertOk()
        ->assertSee('const resumeAt = null;', false);
});

it('starts over when the viewer had barely started or practically finished', function (float $position) {
    ['student' => $student, 'moduleContent' => $moduleContent, 'content' => $content] = seedResumeLesson();

    ContentPosition::create(['user_id' => $student->id, 'content_id' => $content->id, 'position' => $position, 'total' => 900]);

    $this->actingAs($student)->get(route('content.show', $moduleContent->id))
        ->assertOk()
        ->assertSee('const resumeAt = null;', false);
})->with([
    'first seconds' => 3,
    'last seconds' => 895,
    'past 95%' => 860,
]);

it('starts YouTube at the resume point instead of seeking', function () {
    ['student' => $student, 'moduleContent' => $moduleContent, 'content' => $content] = seedResumeLesson([
        'file_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ]);

    ContentPosition::create(['user_id' => $student->id, 'content_id' => $content->id, 'position' => 300, 'total' => 900]);

    $this->actingAs($student)->get(route('content.show', $moduleContent->id))
        ->assertOk()
        ->assertSee('const resumeAt = 300;', false)
        ->assertSee('resumeHandled: true', false);
});
