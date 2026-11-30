<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Popular searches, storewide (Phase 5).
 *
 * One row per normalized term anybody has searched for. `term` keeps the
 * display spelling of the first submission ("smartphone"), `normalized_term` is the
 * deduplication key — TextNormalizer's output — so minor spelling or Unicode variants
 * increment one counter instead of splitting the popular list.
 *
 * Written exclusively by LogSearchTerm through an atomic upsert on the unique
 * normalized_term; reads are the /search/popular endpoint's top-N by
 * searches_count, which the (searches_count, last_searched_at) index serves.
 *
 * Nothing here identifies a person — no user id, no IP, no user agent. A
 * customer can see the store's popular terms but the store cannot see a
 * customer's; per-user history is the separate search_histories table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_terms', function (Blueprint $table) {
            $table->id();
            $table->string('normalized_term')->unique();
            $table->string('term');
            $table->unsignedBigInteger('searches_count')->default(0);
            $table->timestamp('last_searched_at')->nullable();
            $table->timestamps();

            $table->index(['searches_count', 'last_searched_at'], 'search_terms_popular_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_terms');
    }
};
