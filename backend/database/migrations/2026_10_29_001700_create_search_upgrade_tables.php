<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. search_index_outbox
        Schema::create('search_index_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 32); // product, category, brand, settings
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('op', 16); // upsert, delete, settings
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['entity', 'entity_id', 'op'], 'search_outbox_entity_op_unique');
            $table->index(['available_at', 'locked_until'], 'search_outbox_claim_index');
        });

        // 2. search_synonyms
        Schema::create('search_synonyms', function (Blueprint $table) {
            $table->id();
            $table->json('terms');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 3. search_runs
        Schema::create('search_runs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32); // reindex, verify, repair
            $table->string('status', 32)->default('queued'); // queued, running, succeeded, failed, cancelled
            $table->unsignedInteger('docs_total')->default(0);
            $table->unsignedInteger('docs_indexed')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['type', 'status'], 'search_runs_type_status_index');
        });

        // 4. search_term_daily
        Schema::create('search_term_daily', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('normalized_term', 255);
            $table->unsignedInteger('searches')->default(0);
            $table->unsignedInteger('zero_results')->default(0);
            $table->unsignedInteger('searches_count')->default(0);
            $table->unsignedInteger('zero_results_count')->default(0);
            $table->timestamps();

            $table->unique(['date', 'normalized_term'], 'search_term_daily_date_term_unique');
            $table->index('date', 'search_term_daily_date_index');
        });

        // 5. extend search_terms
        Schema::table('search_terms', function (Blueprint $table) {
            $table->unsignedInteger('zero_results_count')->default(0)->after('searches_count');
            $table->unsignedInteger('last_results_count')->nullable()->after('zero_results_count');
        });
    }

    public function down(): void
    {
        Schema::table('search_terms', function (Blueprint $table) {
            $table->dropColumn(['zero_results_count', 'last_results_count']);
        });

        Schema::dropIfExists('search_term_daily');
        Schema::dropIfExists('search_runs');
        Schema::dropIfExists('search_synonyms');
        Schema::dropIfExists('search_index_outbox');
    }
};
