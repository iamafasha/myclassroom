<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Where one person stopped in one block, so it resumes there on any device:
 * - video: `position` is seconds in, `total` the duration;
 * - PDF: `position` is page + fraction down that page (4.35 = 35% into page 4),
 *   `total` the page count.
 */
class ContentPosition extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'position' => 'float',
            'total' => 'float',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function content()
    {
        return $this->belongsTo(Content::class);
    }

    /** The saved position for `$user` in `$content`, or null if none. */
    public static function positionFor($user, Content|int $content): ?float
    {
        return static::rowFor($user, $content)?->position;
    }

    public static function rowFor($user, Content|int $content): ?self
    {
        $userId = $user instanceof User ? $user->id : $user;
        $contentId = $content instanceof Content ? $content->id : $content;

        if (! $userId) {
            return null;
        }

        return static::where('user_id', $userId)->where('content_id', $contentId)->first();
    }
}
