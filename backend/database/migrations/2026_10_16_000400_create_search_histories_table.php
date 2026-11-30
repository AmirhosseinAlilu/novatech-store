<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Per-user search history (Phase 5).
 *
 * What GET /search/history serves: the terms *this signed-in user* asked for,
 * most recent first. One row per (user, normalized term) — searching the same
 * thing twice bumps search_count and refreshes last_searched_at rather than
 * stacking duplicates, and DELETE /search/history removes rows, not searches.
 *
 * user_id cascades so the history dies with the account; there is nothing here
 * an admin needs to outlive its owner. The same nothing-personal rule as
 * search_terms applies: term and counts only, never an IP or a device.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('normalized_term');
            $table->string('term');
            $table->unsignedInteger('search_count')->default(1);
            $table->timestamp('last_searched_at');
            $table->timestamps();

            $table->unique(['user_id', 'normalized_term'], 'search_histories_user_term_unique');
            $table->index(['user_id', 'last_searched_at'], 'search_histories_user_recent_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_histories');
    }
};
