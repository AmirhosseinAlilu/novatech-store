<?php

use App\Models\Permission;
use App\Models\User;
use App\Services\Settings\SettingService;
use App\Support\Admin\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('creates all search upgrade database tables and columns', function () {
    expect(Schema::hasTable('search_index_outbox'))->toBeTrue()
        ->and(Schema::hasColumns('search_index_outbox', [
            'id', 'entity', 'entity_id', 'op', 'attempts', 'available_at', 'locked_until', 'last_error', 'created_at', 'updated_at',
        ]))->toBeTrue();

    expect(Schema::hasTable('search_synonyms'))->toBeTrue()
        ->and(Schema::hasColumns('search_synonyms', [
            'id', 'terms', 'is_active', 'created_by', 'created_at', 'updated_at',
        ]))->toBeTrue();

    expect(Schema::hasTable('search_runs'))->toBeTrue()
        ->and(Schema::hasColumns('search_runs', [
            'id', 'type', 'status', 'docs_total', 'docs_indexed', 'error', 'started_at', 'finished_at', 'started_by', 'meta',
        ]))->toBeTrue();

    expect(Schema::hasTable('search_term_daily'))->toBeTrue()
        ->and(Schema::hasColumns('search_term_daily', [
            'id', 'date', 'normalized_term', 'searches', 'zero_results',
        ]))->toBeTrue();

    expect(Schema::hasColumns('search_terms', [
        'zero_results_count', 'last_results_count',
    ]))->toBeTrue();
});

it('verifies search permissions and role bundles', function () {
    expect(AdminPermissions::ALL)->toContain('search.view')
        ->and(AdminPermissions::ALL)->toContain('search.manage')
        ->and(AdminPermissions::ALL)->toContain('search.reindex');

    $productManager = AdminPermissions::rolePermissions('product_manager');
    expect($productManager)->toContain('search.view')
        ->and($productManager)->toContain('search.manage')
        ->and($productManager)->not->toContain('search.reindex');

    $manager = AdminPermissions::rolePermissions('manager');
    expect($manager)->toContain('search.view')
        ->and($manager)->toContain('search.manage')
        ->and($manager)->toContain('search.reindex');
});

it('allows search.meilisearch_enabled in SettingService', function () {
    expect(array_key_exists('search.meilisearch_enabled', SettingService::ALLOWED_SETTINGS))->toBeTrue();
    expect(SettingService::get('search.meilisearch_enabled'))->toBeBool();
});
