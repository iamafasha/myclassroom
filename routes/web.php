<?php

use Illuminate\Support\Facades\Route;


// Public: anyone can find courses, signed in or not.
Route::get('/', [App\Http\Controllers\LandingController::class, 'index'])->name('home');
Route::view('/privacy', 'legal.privacy')->name('privacy');
Route::view('/cookies', 'legal.cookies')->name('cookies');
Route::get('/sitemap.xml', [App\Http\Controllers\LandingController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow:\n\nSitemap: " . route('sitemap') . "\n", 200, ['Content-Type' => 'text/plain']));

// A course's one address. People in the course get the course browser; everyone else
// gets its public page (see the component's mount).
\Livewire\Volt\Volt::route('/course/{courseSlug}', 'classroom-dashboard')->name('course.show');

// Same idea for a class: its admin manages it, members go in, everyone else sees its public page.
\Livewire\Volt\Volt::route('/classes/{classroom}', 'classes.show')->name('classes.show');

Route::middleware('auth')->group(function () {
    \Livewire\Volt\Volt::route('/dashboard', 'home')->name('dashboard');
    \Livewire\Volt\Volt::route('/browse', 'classroom-dashboard')->name('browse');
    Route::post('/classes/{classroom}/join', [App\Http\Controllers\LandingController::class, 'join'])->name('classes.join');
    \Livewire\Volt\Volt::route('/classes', 'classes.index')->name('classes.index');
    \Livewire\Volt\Volt::route('/classes/{classroom}/courses/add', 'classes.courses-add')->name('classes.courses.add');
    \Livewire\Volt\Volt::route('/courses', 'courses.index')->name('courses.index');
    \Livewire\Volt\Volt::route('/content/{moduleContentId}/add', 'create-content-form')->name('content.create');
    \Livewire\Volt\Volt::route('/content/{moduleContentId}/edit/{contentId}', 'create-content-form')->name('content.edit');
    \Livewire\Volt\Volt::route('/course/{courseSlug}/module/{moduleSlug}', 'classroom-dashboard')->name('course.module.show');
    \Livewire\Volt\Volt::route('/content/{moduleContent}', 'content-show')->name('content.show');

    \Livewire\Volt\Volt::route('/files', 'files.index')->name('files.index');

    \Livewire\Volt\Volt::route('/sessions', 'sessions.index')->name('sessions.index');

    // Buying full access to a paid class.
    Route::post('/classes/{classroom}/checkout', [App\Http\Controllers\PaymentController::class, 'checkout'])->name('payments.checkout');
    Route::get('/payments/{reference}/return', [App\Http\Controllers\PaymentController::class, 'return'])->name('payments.return');

    // One request per file, so the file manager can upload several at once and retry just the ones that fail.
    Route::post('/files/upload', function (Illuminate\Http\Request $request) {
        $request->validate([
            'file' => 'required|file',
            'name' => 'nullable|string|max:255',
        ], [
            'file.required' => 'No file was received. It may be larger than the server allows.',
        ]);

        $upload = $request->file('file');
        $name = trim((string) $request->input('name'));

        $file = App\Models\File::create([
            'user_id' => $request->user()->id,
            'name' => $name !== '' ? $name : $upload->getClientOriginalName(),
            'file_path' => $upload->store('uploads', 'public'),
            'file_type' => App\Models\File::typeForExtension($upload->getClientOriginalExtension()),
            'size' => $upload->getSize(),
        ]);

        // The full picker shape, so a file uploaded inline can be rendered without another round trip.
        return response()->json($file->pickerEntry());
    })->name('files.upload');

    Route::get('/live-class/{liveClass}/calendar.ics', function (App\Models\LiveClassContent $liveClass) {
        abort_unless($liveClass->isVisibleTo(auth()->user()), 403);

        return response($liveClass->toIcs(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . Illuminate\Support\Str::slug($liveClass->calendarTitle()) . '.ics"',
        ]);
    })->name('live-class.ics');
    
    // Progress belongs to the person reading, not to the lesson.
    Route::post('/content/{moduleContent}/toggle-complete', function (App\Models\ModuleContent $moduleContent) {
        abort_if($moduleContent->isLockedFor(request()->user()), 403, 'This lesson is locked.');
        $moduleContent->toggleCompletedFor(request()->user());
        return back();
    })->name('content.toggle-complete');

    // Where the reader is in a video or PDF block, saved as they go so it resumes there on
    // any device. Only for a block in a lesson of a course they can see.
    Route::post('/blocks/{content}/position', function (Illuminate\Http\Request $request, App\Models\Content $content) {
        abort_unless(
            $content->contentable instanceof App\Models\VideoContent || $content->contentable instanceof App\Models\PdfNotesContent,
            404
        );

        $courseIds = $content->moduleContents()->with('module')->get()->pluck('module.course_id')->filter();
        abort_unless(
            $courseIds->isNotEmpty() && App\Models\Course::visibleTo($request->user())->whereIn('id', $courseIds)->exists(),
            403
        );

        $data = $request->validate([
            'position' => ['required', 'numeric', 'min:0', 'max:86400'],
            'total' => ['nullable', 'numeric', 'min:0', 'max:86400'],
        ]);

        App\Models\ContentPosition::updateOrCreate(
            ['user_id' => $request->user()->id, 'content_id' => $content->id],
            ['position' => $data['position'], 'total' => $data['total'] ?? null],
        );

        return response()->noContent();
    })->name('content.position');

    Route::post('/content/{moduleContent}/submit-quiz', function (Illuminate\Http\Request $request, App\Models\ModuleContent $moduleContent) {
        abort_if($moduleContent->isLockedFor($request->user()), 403, 'This lesson is locked.');
        $quiz = $moduleContent->contents->first(fn ($content) => $content->contentable instanceof App\Models\QuizContent)?->contentable;
        $questions = $quiz->questions ?? [];
        
        $userAnswers = $request->input('answers', []);
        
        $correctCount = 0;
        $totalQuestions = count($questions);
        
        foreach ($questions as $qIndex => $q) {
            $expected = array_map('intval', $q['correct_answers'] ?? []);
            sort($expected);
            
            $given = isset($userAnswers[$qIndex]) ? array_map('intval', (array)$userAnswers[$qIndex]) : [];
            sort($given);
            
            if ($expected === $given) {
                $correctCount++;
            }
        }
        
        $moduleContent->markCompletedFor(request()->user(), $correctCount . '/' . $totalQuestions);

        return back();
    })->name('content.submit-quiz');
});

// Gateways call this server to server: no login, and exempt from CSRF in bootstrap/app.php.
Route::post('/webhooks/payments/{gateway}', [App\Http\Controllers\PaymentController::class, 'webhook'])->name('payments.webhook');

require __DIR__.'/auth.php';
