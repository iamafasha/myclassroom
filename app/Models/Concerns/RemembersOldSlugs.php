<?php

namespace App\Models\Concerns;

use App\Models\SlugRedirect;

/**
 * Keeps a record of every slug a model gives up, so links to its old address can be
 * sent on to the new one. Models whose slugs are only unique within a parent override
 * slugScopeId().
 */
trait RemembersOldSlugs
{
    protected static function bootRemembersOldSlugs(): void
    {
        static::updated(function ($model) {
            $old = $model->getOriginal('slug');

            if (! $model->wasChanged('slug') || ! $old) {
                return;
            }

            SlugRedirect::updateOrCreate(
                ['sluggable_type' => static::class, 'scope_id' => $model->slugScopeId(), 'slug' => $old],
                ['sluggable_id' => $model->getKey()],
            );
        });

        static::deleted(function ($model) {
            if (! method_exists($model, 'isForceDeleting') || $model->isForceDeleting()) {
                SlugRedirect::where('sluggable_type', static::class)->where('sluggable_id', $model->getKey())->delete();
            }
        });
    }

    /** What the slug must be unique within: 0 for "everything of this type". */
    public function slugScopeId(): int
    {
        return 0;
    }

    /** The model that used to answer to this slug, if any. */
    public static function findByOldSlug(string $slug, int $scopeId = 0): ?static
    {
        $id = SlugRedirect::where('sluggable_type', static::class)
            ->where('scope_id', $scopeId)
            ->where('slug', $slug)
            ->value('sluggable_id');

        return $id ? static::find($id) : null;
    }
}
