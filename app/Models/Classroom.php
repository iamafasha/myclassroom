<?php

namespace App\Models;

use App\Notifications\ClassroomInvitation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use App\Models\Course;

class Classroom extends Model
{
    use Concerns\RemembersOldSlugs, SoftDeletes;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (Classroom $classroom) {
            $classroom->slug ??= self::uniqueSlug((string) $classroom->title);
        });
    }

    /** A slug from the title, unique across classes (soft-deleted ones included). */
    public static function uniqueSlug(string $title, $ignoreId = null): string
    {
        $base = \Illuminate\Support\Str::slug($title) ?: 'class';
        $slug = ctype_digit($base) ? 'class-' . $base : $base;
        $root = $slug;

        for ($i = 2; self::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = $root . '-' . $i;
        }

        return $slug;
    }

    /** URLs use the slug: /classes/open-physics. */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Old links (by id, or by a slug the class has since changed) keep working. */
    public function resolveRouteBinding($value, $field = null)
    {
        if ($field) {
            return parent::resolveRouteBinding($value, $field);
        }

        return $this->where('slug', $value)->first()
            ?? (ctype_digit((string) $value) ? $this->whereKey($value)->first() : null)
            ?? static::findByOldSlug((string) $value);
    }

    /**
     * The class's one address, /classes/{slug}: the management page for its admin, the
     * class itself for members, and its public page for everyone else.
     */
    public function url(): string
    {
        return route('classes.show', $this);
    }

    /**
     * What kind of learning each class offers, read from what its courses contain:
     * "Self paced" (or "Live classes"), then video, quizzes, exercises, mentor sessions,
     * and "Free preview" for a paid class with preview lessons. Two queries for any
     * number of classes.
     *
     * @return array<int, list<string>> labels keyed by class id
     */
    public static function featuresFor($classrooms): array
    {
        $classrooms = collect($classrooms)->keyBy('id');

        if ($classrooms->isEmpty()) {
            return [];
        }

        $lessons = fn () => \Illuminate\Support\Facades\DB::table('classroom_course as cc')
            ->join('modules as m', 'm.course_id', '=', 'cc.course_id')
            ->join('module_contents as mc', 'mc.module_id', '=', 'm.id')
            ->whereIn('cc.classroom_id', $classrooms->keys());

        $blocks = $lessons()
            ->join('content_module_content as cmc', 'cmc.module_content_id', '=', 'mc.id')
            ->join('contents as c', 'c.id', '=', 'cmc.content_id')
            ->whereNull('cmc.removed_at')
            ->groupBy('cc.classroom_id', 'c.contentable_type')
            ->selectRaw('cc.classroom_id, c.contentable_type, max(case when cmc.is_exercise then 1 else 0 end) as has_exercise')
            ->get()
            ->groupBy('classroom_id');

        $withPreviews = $lessons()->where('mc.is_free_preview', true)->distinct()->pluck('cc.classroom_id')->flip();

        return $classrooms->map(function (Classroom $classroom, $id) use ($blocks, $withPreviews) {
            $rows = $blocks->get($id, collect());
            $has = fn (string $class) => $rows->contains('contentable_type', $class);

            return array_values(array_filter([
                $has(LiveClassContent::class) ? 'Live classes' : 'Self paced',
                $has(VideoContent::class) ? 'Video lessons' : null,
                $has(QuizContent::class) ? 'Quizzes' : null,
                $rows->contains(fn ($row) => (int) $row->has_exercise === 1) ? 'Exercises' : null,
                $has(SessionContent::class) ? 'Mentor sessions' : null,
                $classroom->isPaid() && $withPreviews->has($id) ? 'Free preview' : null,
            ]));
        })->all();
    }

    /** Public classes, the ones anyone may find and join. */
    public function scopeListed($query)
    {
        return $query->where('is_public', true);
    }

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'price' => 'decimal:2',
        ];
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot('unlocked_at')->withTimestamps();
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /** A class with a price: members see only the free preview lessons until they pay. */
    public function isPaid(): bool
    {
        return $this->price !== null && (float) $this->price > 0;
    }

    /** "KES 2,500" or "USD 19.99"; whole amounts drop the cents. */
    public function priceLabel(): ?string
    {
        if (! $this->isPaid()) {
            return null;
        }

        $amount = (float) $this->price;
        $decimals = floor($amount) == $amount ? 0 : 2;

        return $this->currency . ' ' . number_format($amount, $decimals);
    }

    /**
     * Sets or clears the price. Turning a free class into a paid one keeps everyone
     * already in it unlocked: they joined for free and don't lose what they had.
     */
    public function setPrice($price, ?string $currency = null): void
    {
        $price = $price === null || $price === '' || (float) $price <= 0 ? null : round((float) $price, 2);
        $wasPaid = $this->isPaid();

        $this->price = $price;
        $this->currency = $price === null ? null : strtoupper($currency ?: config('payments.currency'));
        $this->save();

        if (! $wasPaid && $this->isPaid()) {
            $this->users()->newPivotStatement()
                ->where('classroom_id', $this->id)
                ->whereNull('unlocked_at')
                ->update(['unlocked_at' => now()]);
        }
    }

    /**
     * Whether the user gets every lesson, not just the previews: always in a free
     * class, always for the admin, otherwise once they've paid or been invited.
     */
    public function hasUnlocked($user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        if (! $this->isPaid() || $this->isAdministeredBy($userId)) {
            return true;
        }

        return $this->users()
            ->where('users.id', $userId)
            ->whereNotNull('classroom_user.unlocked_at')
            ->exists();
    }

    /**
     * Joins the class on one's own (a public class from Discover). In a paid class that
     * starts as a preview, unless they paid before, left, and are coming back.
     */
    public function join($user): void
    {
        $userId = $user instanceof User ? $user->id : $user;

        if ($this->hasMember($userId)) {
            return;
        }

        $paidBefore = $this->payments()
            ->where('user_id', $userId)
            ->where('status', Payment::SUCCESSFUL)
            ->exists();

        $this->users()->attach($userId, ['unlocked_at' => $paidBefore ? now() : null]);
    }

    /** Gives full access, joining the class first if needed. Keeps the first unlock time. */
    public function unlockFor($user): void
    {
        $userId = $user instanceof User ? $user->id : $user;

        if (! $this->hasMember($userId)) {
            $this->users()->attach($userId, ['unlocked_at' => now()]);

            return;
        }

        $this->users()->newPivotStatement()
            ->where('classroom_id', $this->id)
            ->where('user_id', $userId)
            ->whereNull('unlocked_at')
            ->update(['unlocked_at' => now(), 'updated_at' => now()]);
    }

    /** In the order the manager arranged them, not alphabetically. */
    public function courses()
    {
        return $this->belongsToMany(Course::class)
            ->withPivot('sort_order')
            ->orderByPivot('sort_order')
            ->orderBy('courses.title');
    }

    /** Per-person exclusions and sign-offs across this class's courses. */
    public function courseEnrollments()
    {
        return $this->hasMany(CourseEnrollment::class);
    }

    /**
     * Renumber this class's courses 0..n-1 in their current order, so the positions
     * are contiguous before a swap. Attaching a course leaves it at 0 alongside
     * whatever else has never been ordered, and a detach leaves a hole.
     */
    public function resequenceCourses(): \Illuminate\Support\Collection
    {
        $courses = $this->courses()->get();

        foreach ($courses->values() as $position => $course) {
            if ((int) $course->pivot->sort_order !== $position) {
                $this->courses()->updateExistingPivot($course->id, ['sort_order' => $position]);
                $course->pivot->sort_order = $position;
            }
        }

        return $courses->values();
    }

    /**
     * Swap a course with its neighbour, `$offset` being -1 for up and +1 for down.
     * Returns false when it is already at that end.
     */
    public function moveCourse($courseId, int $offset): bool
    {
        $courses = $this->resequenceCourses();

        $index = $courses->search(fn (Course $course) => (int) $course->id === (int) $courseId);
        $target = $index === false ? null : $index + $offset;

        if ($index === false || $target < 0 || $target > $courses->count() - 1) {
            return false;
        }

        $this->courses()->updateExistingPivot($courses[$index]->id, ['sort_order' => $target]);
        $this->courses()->updateExistingPivot($courses[$target]->id, ['sort_order' => $index]);

        return true;
    }

    /**
     * Add a course to this classroom at the top of the syllabus (sort_order = 0),
     * shifting all existing courses down.
     */
    public function addCourse($courseId): void
    {
        $id = $courseId instanceof Course ? $courseId->id : $courseId;

        $this->resequenceCourses();
        \Illuminate\Support\Facades\DB::table('classroom_course')
            ->where('classroom_id', $this->id)
            ->increment('sort_order');

        $this->courses()->attach($id, ['sort_order' => 0]);
    }

    /**
     * The enrolment row for one person on one course, created on first use. Only ever
     * called for a course this class actually teaches.
     */
    public function enrollmentFor($course, $user): CourseEnrollment
    {
        return CourseEnrollment::firstOrNew([
            'classroom_id' => $this->id,
            'course_id' => $course instanceof Course ? $course->id : $course,
            'user_id' => $user instanceof User ? $user->id : $user,
        ]);
    }

    public function isFirstCourse($course): bool
    {
        $courseId = $course instanceof Course ? $course->id : $course;
        $first = $this->courses()->first();

        return $first !== null && (int) $first->id === (int) $courseId;
    }

    public function previousCourseFor($course): ?Course
    {
        $courseId = $course instanceof Course ? $course->id : $course;
        $courses = $this->courses()->get();
        $index = $courses->search(fn (Course $c) => (int) $c->id === (int) $courseId);

        if ($index === false || $index === 0) {
            return null;
        }

        return $courses[$index - 1];
    }

    public function nextCourseFor($course): ?Course
    {
        $courseId = $course instanceof Course ? $course->id : $course;
        $courses = $this->courses()->get();
        $index = $courses->search(fn (Course $c) => (int) $c->id === (int) $courseId);

        if ($index === false || $index >= $courses->count() - 1) {
            return null;
        }

        return $courses[$index + 1];
    }

    public function isCourseFinishedFor($course, $user): bool
    {
        $courseModel = $course instanceof Course ? $course : Course::find($course);
        if (! $courseModel) {
            return false;
        }

        $userId = $user instanceof User ? $user->id : $user;

        // 1. Signed off / marked completed by manager
        $enrollment = $this->courseEnrollments()
            ->where('course_id', $courseModel->id)
            ->where('user_id', $userId)
            ->first();

        if ($enrollment && $enrollment->isCompleted()) {
            return true;
        }

        // 2. All lessons in course completed by user
        return $courseModel->areAllLessonsCompletedBy($userId);
    }

    public function canPromoteStudent($course, $user): bool
    {
        $courseId = $course instanceof Course ? $course->id : $course;
        $userId = $user instanceof User ? $user->id : $user;

        if (! $this->hasMember($userId)) {
            return false;
        }

        if (! $this->courses()->whereKey($courseId)->exists()) {
            return false;
        }

        // First course does not need promotion (enrolled by default)
        if ($this->isFirstCourse($courseId)) {
            return false;
        }

        // Teachers may promote whether or not the previous course is finished
        return ! $this->enrollmentFor($courseId, $userId)->isPromoted();
    }

    public function promoteStudent($course, $user, $promotedBy = null): bool
    {
        if (! $this->canPromoteStudent($course, $user)) {
            return false;
        }

        $enrollment = $this->enrollmentFor($course, $user);
        $enrollment->promoted_at = now();
        $enrollment->promoted_by = $promotedBy instanceof User ? $promotedBy->id : $promotedBy;
        $enrollment->removed_at = null;
        $enrollment->save();

        return true;
    }

    public function demoteStudent($course, $user): bool
    {
        $enrollment = $this->enrollmentFor($course, $user);
        $enrollment->promoted_at = null;
        $enrollment->promoted_by = null;
        $enrollment->save();

        return true;
    }

    public function hasAccessToCourse($course, $user): bool
    {
        $courseId = $course instanceof Course ? $course->id : $course;
        $userId = $user instanceof User ? $user->id : $user;

        if (! $this->hasMember($userId)) {
            return false;
        }

        if (! $this->courses()->whereKey($courseId)->exists()) {
            return false;
        }

        $enrollment = $this->enrollmentFor($courseId, $userId);
        if ($enrollment->isRemoved()) {
            return false;
        }

        // First course is accessible by default
        if ($this->isFirstCourse($courseId)) {
            return true;
        }

        // Subsequent courses require a teacher's promotion
        return $enrollment->isPromoted();
    }

    public function isAdministeredBy($user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $this->admin_id !== null && (int) $this->admin_id === (int) $userId;
    }

    /**
     * Puts an email address in this class, whether or not it belongs to an account yet.
     * Unknown addresses get a partial account they complete themselves at registration.
     *
     * @return string One of: added (existing account), invited (new partial account),
     *                already (nothing to do).
     */
    public function inviteByEmail(string $email, User $invitedBy): array
    {
        $email = strtolower(trim($email));

        $user = User::where('email', $email)->first();
        $isNew = false;

        if (! $user) {
            $user = User::create([
                'email' => $email,
                'invited_at' => now(),
                'invited_by' => $invitedBy->id,
            ]);

            $isNew = true;
        }

        if ($this->isAdministeredBy($user)) {
            return ['user' => $user, 'status' => 'already'];
        }

        // An invitation is a seat: someone previewing a paid class is unlocked by it.
        if ($this->hasMember($user)) {
            $this->unlockFor($user);

            return ['user' => $user, 'status' => 'already'];
        }

        $this->users()->attach($user->id, ['unlocked_at' => now()]);

        $user->notify(new ClassroomInvitation($this, $invitedBy));

        return ['user' => $user, 'status' => $isNew ? 'invited' : 'added'];
    }

    public function hasMember($user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $this->users()->where('users.id', $userId)->exists();
    }

    /**
     * Public classes anyone may find and join: not mine, not already joined.
     */
    public function scopeJoinableBy($query, $user)
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $query->where('is_public', true)
            ->where('admin_id', '!=', $userId)
            ->whereDoesntHave('users', fn ($u) => $u->where('users.id', $userId));
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%' . $term . '%';

        // A class is found by its own name and description, its teacher, or what it teaches.
        return $query->where(function ($q) use ($like) {
            $q->where('classrooms.title', 'like', $like)
                ->orWhere('classrooms.description', 'like', $like)
                ->orWhereHas('admin', fn ($a) => $a->where('name', 'like', $like))
                ->orWhereHas('courses', fn ($c) => $c->where('courses.title', 'like', $like)
                    ->orWhere('courses.description', 'like', $like));
        });
    }
}
