<?php

use App\Models\Permission;
use App\Models\Search\SearchSynonym;
use App\Models\User;
use Database\Seeders\SearchSynonymsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('search_synonyms')->delete();
    DB::table('search_index_outbox')->delete();

    Permission::firstOrCreate(['name' => 'search.manage']);
    Permission::firstOrCreate(['name' => 'search.view']);

    $this->admin = User::factory()->create();
    $this->admin->givePermissionTo(['search.manage', 'search.view']);
});

describe('SearchSynonymsSeeder and Golden Dataset', function () {
    it('seeds starter English synonyms from json file', function () {
        $this->seed(SearchSynonymsSeeder::class);

        expect(SearchSynonym::count())->toBeGreaterThanOrEqual(15);

        // Check settings outbox enqueue
        $outbox = DB::table('search_index_outbox')
            ->where('entity', 'settings')
            ->where('op', 'settings')
            ->first();

        expect($outbox)->not->toBeNull();
    });

    it('contains at least 80 golden queries in search-golden.json', function () {
        $path = database_path('seeders/data/search-golden.json');
        expect(File::exists($path))->toBeTrue();

        $data = json_decode(File::get($path), true);
        expect(count($data))->toBeGreaterThanOrEqual(80);
    });
});

describe('Admin Synonyms API', function () {
    it('lists synonyms with pagination and search filter', function () {
        SearchSynonym::create(['terms' => ['smartphone', 'cellphone', 'mobile']]);
        SearchSynonym::create(['terms' => ['laptop', 'notebook', 'ultrabook']]);

        $res = $this->actingAs($this->admin)->getJson('/api/v1/admin/search/synonyms');
        $res->assertOk()
            ->assertJsonPath('meta.total', 2);

        $filteredRes = $this->actingAs($this->admin)->getJson('/api/v1/admin/search/synonyms?q=mobile');
        $filteredRes->assertOk();
        expect($filteredRes->json('data.0.terms'))->toContain('smartphone');
    });

    it('creates synonym group with normalization and outbox notification', function () {
        $payload = [
            'terms' => ['headphone', 'headset', 'earphones'],
            'is_active' => true,
        ];

        $res = $this->actingAs($this->admin)->postJson('/api/v1/admin/search/synonyms', $payload);
        $res->assertCreated()
            ->assertJsonPath('data.is_active', true);

        expect(SearchSynonym::count())->toBe(1);

        $outbox = DB::table('search_index_outbox')
            ->where('entity', 'settings')
            ->where('op', 'settings')
            ->first();

        expect($outbox)->not->toBeNull();
    });

    it('rejects creating synonym group with fewer than 2 distinct terms', function () {
        $res = $this->actingAs($this->admin)->postJson('/api/v1/admin/search/synonyms', [
            'terms' => ['single'],
        ]);

        $res->assertUnprocessable();
    });

    it('updates and deletes synonym group', function () {
        $synonym = SearchSynonym::create(['terms' => ['mouse', 'trackpad']]);

        // Update
        $updRes = $this->actingAs($this->admin)->putJson("/api/v1/admin/search/synonyms/{$synonym->id}", [
            'terms' => ['mouse', 'trackpad', 'pointer'],
        ]);
        $updRes->assertOk();
        expect($synonym->fresh()->terms)->toContain('pointer');

        // Delete
        $delRes = $this->actingAs($this->admin)->deleteJson("/api/v1/admin/search/synonyms/{$synonym->id}");
        $delRes->assertOk();
        expect(SearchSynonym::count())->toBe(0);
    });

    it('previews matching synonyms for a term', function () {
        SearchSynonym::create(['terms' => ['smartphone', 'cellphone', 'mobile']]);

        $res = $this->actingAs($this->admin)->getJson('/api/v1/admin/search/synonyms/preview?term=mobile');
        $res->assertOk();

        expect($res->json('data.synonyms'))->toContain('smartphone')
            ->and($res->json('data.synonyms'))->toContain('cellphone')
            ->and($res->json('data.synonyms'))->not->toContain('mobile');
    });
});

describe('SearchEvaluateCommand', function () {
    it('executes search evaluation against database engine in json format', function () {
        $this->artisan('search:evaluate', [
            '--engine' => 'database',
            '--k' => 5,
            '--json' => true,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('"engines"');
    });
});
