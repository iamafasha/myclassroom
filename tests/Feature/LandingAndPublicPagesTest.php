<?php

use App\Models\{Classroom, Course, Module, ModuleContent, User};

/** A course in a public class (optionally paid), with one module and two lessons. */
function seedListedCourse(array $classAttributes = [], ?float $price = null, string $courseTitle = 'Physics 101'): array
{
    $teacher = User::factory()->create(['name' => 'Grace Hopper']);

    $classroom = Classroom::create(array_merge(['title' => 'Open Physics', 'is_public' => true, 'admin_id' => $teacher->id], $classAttributes));
    if ($price) {
        $classroom->setPrice($price, 'KES');
    }

    $course = Course::create(['title' => $courseTitle, 'slug' => Course::uniqueSlug($courseTitle), 'description' => 'Motion, forces and energy.', 'created_by' => $teacher->id]);
    $classroom->addCourse($course->id);

    $module = Module::create(['course_id' => $course->id, 'title' => 'Week 1', 'slug' => 'week-1', 'sort_order' => 1]);
    ModuleContent::create(['module_id' => $module->id, 'label' => 'What is motion?', 'sort_order' => 1, 'is_free_preview' => true]);
    ModuleContent::create(['module_id' => $module->id, 'label' => 'Newton\'s laws', 'sort_order' => 2]);

    return compact('teacher', 'classroom', 'course', 'module');
}

it('serves the landing page to guests with public classes only', function () {
    seedListedCourse();
    Classroom::create(['title' => 'Secret Chemistry', 'is_public' => false, 'admin_id' => User::factory()->create()->id]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Find the right')
        ->assertSee('Self paced')
        ->assertSee('Open Physics')
        ->assertSee(url('/classes/open-physics'), false)
        ->assertSee('Covers Physics 101.')
        ->assertSee('<link rel="canonical" href="' . url('/') . '">', false)
        ->assertDontSee('Secret Chemistry');
});

it('searches classes by name, teacher and the courses they teach, and filters by price', function () {
    seedListedCourse();
    seedListedCourse(['title' => 'Paid Maths'], 2500, 'Calculus');

    $this->get('/?q=open')->assertSee('Open Physics')->assertDontSee('Paid Maths')
        ->assertSee('noindex', false);
    $this->get('/?q=calculus')->assertSee('Paid Maths')->assertDontSee('Open Physics');
    $this->get('/?q=grace')->assertSee('Open Physics')->assertSee('Paid Maths');
    $this->get('/?q=nothing-like-this')->assertSee('No classes found');

    $this->get('/?price=paid')->assertSee('Paid Maths')->assertSee('KES 2,500')->assertDontSee('Open Physics');
    $this->get('/?price=free')->assertSee('Open Physics')->assertDontSee('Paid Maths');
});

it('gives guests a public class page with its courses, price and search metadata', function () {
    ['classroom' => $classroom] = seedListedCourse(price: 2500);
    $classroom->update(['description' => 'Learn physics from scratch.']);

    $this->get('/classes/open-physics')
        ->assertOk()
        ->assertSee('<title>Open Physics · ' . config('app.name') . '</title>', false)
        ->assertSee('<meta name="description" content="Learn physics from scratch.">', false)
        ->assertSee('<link rel="canonical" href="' . url('/classes/open-physics') . '">', false)
        ->assertSee('"@type":"Course"', false)
        ->assertSee('Physics 101')
        ->assertSee('What is motion?')
        ->assertSee('Free preview')
        ->assertSee('Self paced')
        ->assertSee('KES 2,500')
        ->assertSee('Sign up to start the free preview');

    expect(session('url.intended'))->toBe($classroom->url());
});

it('serves one class address to its admin, its members and everyone else', function () {
    ['teacher' => $teacher, 'classroom' => $classroom] = seedListedCourse();
    $member = User::factory()->create();
    $classroom->join($member);
    $visitor = User::factory()->create();

    $this->actingAs($teacher)->get('/classes/open-physics')->assertOk()->assertDontSee('application/ld+json', false);
    $this->actingAs($member)->get('/classes/open-physics')->assertRedirect(route('browse', ['class' => $classroom->id]));
    $this->actingAs($visitor)->get('/classes/open-physics')->assertOk()->assertSee('Join this class');

    // The old id address moves, for good, to the slug address.
    $this->actingAs($teacher)->get('/classes/' . $classroom->id)->assertStatus(301)->assertRedirect('/classes/open-physics');

    $private = Classroom::create(['title' => 'Closed', 'admin_id' => $teacher->id]);
    $this->actingAs($visitor)->get($private->url())->assertNotFound();
});

it('keeps private classes and courses out of the landing page, search, sitemap and id lookups', function () {
    seedListedCourse();
    $teacher = User::factory()->create();
    $private = Classroom::create(['title' => 'Secret Chemistry', 'admin_id' => $teacher->id]);
    $hidden = Course::create(['title' => 'Hidden Alchemy', 'slug' => 'hidden-alchemy', 'created_by' => $teacher->id]);
    $private->addCourse($hidden->id);
    $member = User::factory()->create();
    $private->join($member);

    $this->get('/')->assertOk()->assertSee('Open Physics')->assertDontSee('Secret Chemistry')->assertDontSee('Hidden Alchemy');
    $this->get('/?q=Secret')->assertOk()->assertDontSee('Secret Chemistry');
    $this->get('/?q=Alchemy')->assertOk()->assertDontSee('Secret Chemistry')->assertDontSee('Hidden Alchemy');
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('secret-chemistry')->assertDontSee('hidden-alchemy');

    // Stepping through ids must not reveal where a private class or course lives.
    $this->get('/classes/' . $private->id)->assertNotFound();
    $this->actingAs(User::factory()->create())->get('/classes/' . $private->id)->assertNotFound();
    $this->get('/course/' . $hidden->id)->assertNotFound();

    // People who belong still get moved to the current address.
    $this->actingAs($member)->get('/classes/' . $private->id)->assertStatus(301)->assertRedirect($private->url());
    $this->actingAs($member)->get('/course/' . $hidden->id)->assertStatus(301)->assertRedirect($hidden->url());
});

it('gives every class a readable unique slug', function () {
    $admin = User::factory()->create();

    expect(Classroom::create(['title' => 'Open Physics', 'admin_id' => $admin->id])->slug)->toBe('open-physics')
        ->and(Classroom::create(['title' => 'Open Physics', 'admin_id' => $admin->id])->slug)->toBe('open-physics-2')
        ->and(Classroom::create(['title' => '2026', 'admin_id' => $admin->id])->slug)->toBe('class-2026');
});

it('moves the home screen to /dashboard and the course browser to /browse', function () {
    $user = User::factory()->create();

    $this->get('/dashboard')->assertRedirect('/login');
    $this->actingAs($user)->get('/dashboard')->assertOk();
    $this->actingAs($user)->get('/browse')->assertOk();
    expect(route('dashboard'))->toBe(url('/dashboard'));
});

it('gives guests a public course page with search engine metadata', function () {
    ['course' => $course] = seedListedCourse(price: 2500);

    $response = $this->get('/course/physics-101')->assertOk();

    $response->assertSee('<title>Physics 101 · ' . config('app.name') . '</title>', false)
        ->assertSee('<meta name="description" content="Motion, forces and energy.">', false)
        ->assertSee('<link rel="canonical" href="' . url('/course/physics-101') . '">', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('"@type":"Course"', false)
        ->assertSee('What is motion?')
        ->assertSee('Free preview')
        ->assertSee('KES 2,500')
        ->assertSee('Sign up to start the free preview');

    // Signing up from here comes back to the course.
    expect(session('url.intended'))->toBe($course->url());
});

it('shows members the course browser at the same address', function () {
    ['classroom' => $classroom, 'course' => $course] = seedListedCourse();
    $student = User::factory()->create();
    $classroom->join($student);

    $this->actingAs($student)->get('/course/physics-101')
        ->assertOk()
        ->assertDontSee('application/ld+json', false)
        ->assertSee('Week 1');
});

it('sends guests to log in for a course that is not listed', function () {
    $course = Course::create(['title' => 'Hidden', 'slug' => 'hidden']);

    $this->get('/course/hidden')->assertRedirect(route('login'));
    $this->get('/course/does-not-exist')->assertNotFound();
});

it('redirects old id links to the slug address for good', function () {
    ['classroom' => $classroom, 'course' => $course, 'module' => $module] = seedListedCourse();
    $student = User::factory()->create();
    $classroom->join($student);

    $this->actingAs($student)->get('/course/' . $course->id)
        ->assertStatus(301)
        ->assertRedirect('/course/physics-101');

    $this->actingAs($student)->get('/course/' . $course->id . '/module/' . $module->id . '?class=' . $classroom->id)
        ->assertStatus(301)
        ->assertRedirect('/course/physics-101/module/week-1?class=' . $classroom->id);

    $this->actingAs($student)->get('/course/physics-101/module/week-1')->assertOk();
});

it('lets a signed-in visitor join from a class or course page', function () {
    ['classroom' => $classroom, 'course' => $course] = seedListedCourse();
    $visitor = User::factory()->create();

    $this->actingAs($visitor)->get('/course/physics-101')->assertSee('Join this class');

    $this->actingAs($visitor)->post(route('classes.join', $classroom), ['course' => 'physics-101'])
        ->assertRedirect($course->url());
    expect($classroom->hasMember($visitor))->toBeTrue();

    $other = User::factory()->create();
    $this->actingAs($other)->post(route('classes.join', $classroom))->assertRedirect($classroom->url());
    expect($classroom->hasMember($other))->toBeTrue();
});

it('builds readable slugs, unique per course for modules', function () {
    Course::create(['title' => 'Physics 101', 'slug' => 'physics-101']);
    expect(Course::uniqueSlug('Physics 101'))->toBe('physics-101-2');

    $a = Course::create(['title' => 'A', 'slug' => 'a']);
    $b = Course::create(['title' => 'B', 'slug' => 'b']);
    Module::create(['course_id' => $a->id, 'title' => 'Week 1', 'slug' => 'week-1', 'sort_order' => 1]);

    expect(Module::uniqueSlugFor($a->id, 'Week 1'))->toBe('week-1-2')
        ->and(Module::uniqueSlugFor($b->id, 'Week 1'))->toBe('week-1');
});

it('lists public classes and their courses in the sitemap and points robots.txt at it', function () {
    seedListedCourse();

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml')
        ->assertSee('<loc>' . url('/classes/open-physics') . '</loc>', false)
        ->assertSee('<loc>' . url('/course/physics-101') . '</loc>', false);

    $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: ' . url('/sitemap.xml'));
});

it('tags classes with what they offer', function () {
    ['classroom' => $classroom, 'module' => $module] = seedListedCourse(price: 2500);
    $lesson = $module->moduleContents()->first();
    $video = \App\Models\VideoContent::forceCreate(['name' => 'Intro', 'file_url' => 'https://example.com/v.mp4']);
    $lesson->addBlock(\App\Models\Content::create(['contentable_type' => \App\Models\VideoContent::class, 'contentable_id' => $video->id]), isExercise: true);

    expect(Classroom::featuresFor([$classroom])[$classroom->id])
        ->toBe(['Self paced', 'Video lessons', 'Exercises', 'Free preview']);
});

it('serves the privacy and cookie policies, linked from the footer and listed in the sitemap', function () {
    $this->get('/privacy')->assertOk()->assertSee('Privacy policy')->assertSee('Flutterwave')
        ->assertSee('<link rel="canonical" href="' . url('/privacy') . '">', false);
    $this->get('/cookies')->assertOk()->assertSee('Cookie policy')->assertSee(config('session.cookie'))->assertSee('XSRF-TOKEN');

    $this->get('/')->assertOk()
        ->assertSee(route('privacy'), false)
        ->assertSee(route('cookies'), false)
        ->assertSee('id="cookie-notice"', false);

    $this->get('/sitemap.xml')->assertSee('<loc>' . url('/privacy') . '</loc>', false);
});
