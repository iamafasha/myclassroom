<?php

use App\Models\{Classroom, Course, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('public'));

it('uploads a thumbnail when creating a course', function () {
    $owner = User::factory()->create();

    Livewire::actingAs($owner)->test('courses.index')
        ->set('title', 'Physics 101')
        ->set('thumbnail', UploadedFile::fake()->image('cover.jpg', 1280, 720))
        ->call('createCourse')
        ->assertHasNoErrors();

    $course = Course::sole();
    expect($course->thumbnail_path)->toStartWith('course-thumbnails/');
    Storage::disk('public')->assertExists($course->thumbnail_path);
});

it('replaces and removes a thumbnail from the edit form, deleting the old file', function () {
    $owner = User::factory()->create();
    $course = Course::create(['title' => 'Physics', 'slug' => 'physics', 'created_by' => $owner->id]);
    $course->replaceThumbnail(UploadedFile::fake()->image('old.png'));
    $old = $course->thumbnail_path;

    Livewire::actingAs($owner)->test('courses.index')
        ->call('editCourse', $course->id)
        ->set('editThumbnail', UploadedFile::fake()->image('new.webp'))
        ->call('updateCourse')
        ->assertHasNoErrors();

    $new = $course->fresh()->thumbnail_path;
    expect($new)->not->toBe($old);
    Storage::disk('public')->assertMissing($old);
    Storage::disk('public')->assertExists($new);

    Livewire::actingAs($owner)->test('courses.index')
        ->call('editCourse', $course->id)
        ->set('removeEditThumbnail', true)
        ->call('updateCourse');

    expect($course->fresh()->thumbnail_path)->toBeNull();
    Storage::disk('public')->assertMissing($new);
});

it('refuses files that are not images, and SVGs', function (string $name) {
    $owner = User::factory()->create();

    Livewire::actingAs($owner)->test('courses.index')
        ->set('title', 'Physics 101')
        ->set('thumbnail', UploadedFile::fake()->create($name, 10))
        ->call('createCourse')
        ->assertHasErrors('thumbnail');

    expect(Course::count())->toBe(0);
})->with(['notes.pdf', 'logo.svg']);

it('sets the thumbnail from the course browser and only for the owner', function () {
    $owner = User::factory()->create();
    $course = Course::create(['title' => 'Physics', 'slug' => 'physics', 'created_by' => $owner->id]);

    Livewire::actingAs($owner)->test('classroom-dashboard', ['courseSlug' => 'physics'])
        ->call('editCourse')
        ->set('editCourseThumbnail', UploadedFile::fake()->image('cover.jpg'))
        ->call('updateCourse')
        ->assertHasNoErrors();

    expect($course->fresh()->thumbnail_path)->not->toBeNull();
});

it('deletes the image with the course', function () {
    $owner = User::factory()->create();
    $course = Course::create(['title' => 'Physics', 'slug' => 'physics', 'created_by' => $owner->id]);
    $course->replaceThumbnail(UploadedFile::fake()->image('cover.jpg'));
    $path = $course->thumbnail_path;

    $course->delete();

    Storage::disk('public')->assertMissing($path);
});

it('shows the thumbnail on public pages and in link previews', function () {
    $teacher = User::factory()->create();
    $classroom = Classroom::create(['title' => 'Open Physics', 'is_public' => true, 'admin_id' => $teacher->id]);
    $course = Course::create(['title' => 'Physics', 'slug' => 'physics', 'created_by' => $teacher->id]);
    $classroom->addCourse($course->id);
    $course->replaceThumbnail(UploadedFile::fake()->image('cover.jpg'));
    $url = $course->fresh()->thumbnailUrl();

    $this->get('/course/physics')->assertOk()
        ->assertSee('<meta property="og:image" content="' . $url . '">', false)
        ->assertSee('class="cp-cover"', false);
    $this->get('/classes/open-physics')->assertOk()->assertSee('<meta property="og:image" content="' . $url . '">', false);
    $this->get('/')->assertOk()->assertSee($url, false);
});

it('uploads a thumbnail from the course browser New course dialog and shows it in the app', function () {
    $owner = User::factory()->create();

    Livewire::actingAs($owner)->test('classroom-dashboard')
        ->set('newCourseTitle', 'Chemistry')
        ->set('newCourseThumbnail', UploadedFile::fake()->image('cover.jpg', 1280, 720))
        ->call('createCourse')
        ->assertHasNoErrors();

    $course = Course::sole();
    expect($course->thumbnail_path)->not->toBeNull();

    $this->actingAs($owner)->get($course->url())->assertOk()->assertSee($course->thumbnailUrl(), false);
});
