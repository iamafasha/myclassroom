<?php

use App\Models\{Classroom, Course, Module, User};
use Livewire\Livewire;

it('creates a class with a typed web address, tidied, or one made from the title', function () {
    $admin = User::factory()->create();

    Livewire::actingAs($admin)->test('classes.index')
        ->set('title', 'Physics Club')
        ->assertSet('slug', 'physics-club')
        ->set('slug', 'My Physics Club!')
        ->set('title', 'Physics Club 2026')
        ->assertSet('slug', 'My Physics Club!') // a typed address is not overwritten
        ->call('createClassroom')
        ->assertHasNoErrors();

    expect(Classroom::sole()->slug)->toBe('my-physics-club');

    // Made from the title and already taken: numbered rather than refused.
    Livewire::actingAs($admin)->test('classes.index')
        ->set('title', 'My Physics Club')
        ->call('createClassroom')
        ->assertHasNoErrors();

    expect(Classroom::latest('id')->first()->slug)->toBe('my-physics-club-2');
});

it('refuses a typed web address that is taken or only digits', function () {
    $admin = User::factory()->create();
    Classroom::create(['title' => 'Taken', 'admin_id' => $admin->id]);

    Livewire::actingAs($admin)->test('classes.index')
        ->set('title', 'Another class')->set('slug', 'taken')
        ->call('createClassroom')
        ->assertHasErrors(['slug' => 'unique']);

    Livewire::actingAs($admin)->test('classes.index')
        ->set('title', 'Another class')->set('slug', '2026')
        ->call('createClassroom')
        ->assertHasErrors(['slug' => 'not_regex']);
});

it('edits a class web address and redirects the old one', function () {
    $admin = User::factory()->create();
    $classroom = Classroom::create(['title' => 'Open Physics', 'is_public' => true, 'admin_id' => $admin->id]);

    Livewire::actingAs($admin)->test('classes.show', ['classroom' => $classroom])
        ->call('startEditingClass')
        ->assertSet('slug', 'open-physics')
        ->set('slug', 'physics-for-everyone')
        ->call('updateClass')
        ->assertHasNoErrors()
        ->assertRedirect(url('/classes/physics-for-everyone?tab=settings'));

    expect($classroom->fresh()->slug)->toBe('physics-for-everyone');

    $this->get('/classes/open-physics')->assertStatus(301)->assertRedirect('/classes/physics-for-everyone');
    $this->get('/classes/physics-for-everyone')->assertOk();
});

it('edits a course web address on the Courses page and redirects the old one', function () {
    $owner = User::factory()->create();
    $course = Course::create(['title' => 'Physics 101', 'slug' => 'physics-101', 'created_by' => $owner->id]);
    $module = Module::create(['course_id' => $course->id, 'title' => 'Week 1', 'slug' => 'week-1', 'sort_order' => 1]);

    Livewire::actingAs($owner)->test('courses.index')
        ->call('editCourse', $course->id)
        ->set('editSlug', 'Intro to Physics')
        ->call('updateCourse')
        ->assertHasNoErrors();

    expect($course->fresh()->slug)->toBe('intro-to-physics');

    $this->actingAs($owner)->get('/course/physics-101')->assertStatus(301)->assertRedirect('/course/intro-to-physics');
    $this->actingAs($owner)->get('/course/physics-101/module/week-1')->assertStatus(301)->assertRedirect('/course/intro-to-physics/module/week-1');
});

it('sets course and module web addresses from the course browser', function () {
    $owner = User::factory()->create();

    Livewire::actingAs($owner)->test('classroom-dashboard')
        ->set('newCourseTitle', 'Chemistry')
        ->assertSet('newCourseSlug', 'chemistry')
        ->set('newCourseSlug', 'chem-basics')
        ->call('createCourse')
        ->assertRedirect(url('/course/chem-basics'));

    $course = Course::where('slug', 'chem-basics')->sole();

    Livewire::actingAs($owner)->test('classroom-dashboard', ['courseSlug' => 'chem-basics'])
        ->set('newModuleTitle', 'Atoms')
        ->set('newModuleSlug', 'week-one')
        ->call('createModule')
        ->assertRedirect(url('/course/chem-basics/module/week-one'));

    $module = $course->modules()->sole();

    Livewire::actingAs($owner)->test('classroom-dashboard', ['courseSlug' => 'chem-basics', 'moduleSlug' => 'week-one'])
        ->call('editModule', $module->id)
        ->assertSet('editModuleSlug', 'week-one')
        ->set('editModuleSlug', 'atoms')
        ->call('updateModule')
        ->assertRedirect(url('/course/chem-basics/module/atoms'));

    Livewire::actingAs($owner)->test('classroom-dashboard', ['courseSlug' => 'chem-basics', 'moduleSlug' => 'atoms'])
        ->call('editCourse')
        ->set('editCourseSlug', 'chemistry-1')
        ->call('updateCourse')
        ->assertRedirect(url('/course/chemistry-1/module/atoms'));

    $this->actingAs($owner)->get('/course/chem-basics/module/week-one')
        ->assertStatus(301)->assertRedirect('/course/chemistry-1/module/atoms');
});

it('keeps module web addresses unique only within their course', function () {
    $owner = User::factory()->create();
    $a = Course::create(['title' => 'A', 'slug' => 'a', 'created_by' => $owner->id]);
    $b = Course::create(['title' => 'B', 'slug' => 'b', 'created_by' => $owner->id]);
    Module::create(['course_id' => $a->id, 'title' => 'Intro', 'slug' => 'intro', 'sort_order' => 1]);
    Module::create(['course_id' => $a->id, 'title' => 'Next', 'slug' => 'next', 'sort_order' => 2]);

    Livewire::actingAs($owner)->test('classroom-dashboard', ['courseSlug' => 'b'])
        ->set('newModuleTitle', 'Start')->set('newModuleSlug', 'intro')
        ->call('createModule')
        ->assertHasNoErrors();

    $next = Module::where('slug', 'next')->sole();
    Livewire::actingAs($owner)->test('classroom-dashboard', ['courseSlug' => 'a'])
        ->call('editModule', $next->id)
        ->set('editModuleSlug', 'intro')
        ->call('updateModule')
        ->assertHasErrors(['editModuleSlug' => 'unique']);
});
