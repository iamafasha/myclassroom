<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Slugs a class, course or module used to have, so their old addresses redirect to
     * the current one instead of breaking. scope_id is the course for a module, whose
     * slugs are only unique within its course; null for everything else.
     */
    public function up(): void
    {
        Schema::create('slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('sluggable_type');
            $table->unsignedBigInteger('sluggable_id');
            $table->unsignedBigInteger('scope_id')->default(0);
            $table->string('slug');
            $table->timestamps();

            $table->unique(['sluggable_type', 'scope_id', 'slug']);
            $table->index(['sluggable_type', 'sluggable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slug_redirects');
    }
};
