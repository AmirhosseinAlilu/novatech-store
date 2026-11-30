<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Messaging\MessageSuppression;
use App\Models\Messaging\SmsMessage;
use App\Models\Permission;
use App\Models\User;
use App\Services\Messaging\PhoneNumber;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('messaging.sms.driver', 'null');
});

describe('Admin Messaging Management API', function () {
    it('returns overview metrics on GET /api/v1/admin/messaging/overview', function () {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $perm = Permission::firstOrCreate(['name' => 'messaging.view']);
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/messaging/overview')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'enabled',
                    'driver',
                    'sent_today',
                    'daily_cap',
                    'sent_24h',
                    'failed_24h',
                    'active_suppressions',
                ],
            ]);
    });

    it('returns settings and updates settings with messaging.manage permission and audit log', function () {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $permView = Permission::firstOrCreate(['name' => 'messaging.view']);
        $permManage = Permission::firstOrCreate(['name' => 'messaging.manage']);
        $admin->permissions()->syncWithoutDetaching([$permView->id, $permManage->id]);

        // 1. GET settings
        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/messaging/settings')
            ->assertOk()
            ->assertJsonPath('data.enabled', true);

        // 2. PUT settings (toggle kill switch off)
        $this->actingAs($admin, 'web')
            ->putJson('/api/v1/admin/messaging/settings', [
                'enabled' => false,
                'daily_cap' => 1000,
            ])
            ->assertOk()
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.daily_cap', 1000);

        expect(SettingService::get('messaging.sms.enabled'))->toBeFalse()
            ->and(SettingService::get('messaging.sms.daily_cap'))->toBe(1000);

        expect(AuditLog::where('action', 'messaging.settings_updated')->exists())->toBeTrue();
    });

    it('lists and filters SMS messages on GET /api/v1/admin/messaging/sms', function () {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $perm = Permission::firstOrCreate(['name' => 'messaging.view']);
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        SmsMessage::create([
            'purpose' => 'transactional',
            'recipient_hash' => hash('sha256', 'p1'),
            'recipient_masked' => '+1555***1111',
            'template' => 'order_paid',
            'status' => 'sent',
        ]);

        SmsMessage::create([
            'purpose' => 'marketing',
            'recipient_hash' => hash('sha256', 'p2'),
            'recipient_masked' => '+1555***2222',
            'template' => 'abandoned_cart',
            'status' => 'failed',
        ]);

        // Filter by purpose = transactional
        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/messaging/sms?purpose=transactional')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.purpose', 'transactional');
    });

    it('resends failed transactional SMS and rejects resending OTP or marketing', function () {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $perm = Permission::firstOrCreate(['name' => 'messaging.manage']);
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        // 1. Failed transactional SMS
        $tx = SmsMessage::create([
            'purpose' => 'transactional',
            'recipient_hash' => hash('sha256', 'p1'),
            'recipient_masked' => '+1555***1111',
            'template' => 'order_paid',
            'params_meta' => ['raw_receptor' => '+15551111111', 'number' => 'ORD-1'],
            'body' => 'Order paid',
            'status' => 'failed',
            'error' => 'Connection timeout',
        ]);

        $this->actingAs($admin, 'web')
            ->postJson("/api/v1/admin/messaging/sms/{$tx->id}/resend")
            ->assertOk();

        expect(in_array($tx->fresh()->status, ['queued', 'sent'], true))->toBeTrue()
            ->and(AuditLog::where('action', 'messaging.sms_resend')->where('entity_id', $tx->id)->exists())->toBeTrue();

        // 2. OTP message cannot be resent
        $otp = SmsMessage::create([
            'purpose' => 'otp',
            'recipient_hash' => hash('sha256', 'p2'),
            'recipient_masked' => '+1555***2222',
            'template' => 'auth_otp',
            'status' => 'failed',
        ]);

        $this->actingAs($admin, 'web')
            ->postJson("/api/v1/admin/messaging/sms/{$otp->id}/resend")
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'cannot_resend_otp');

        // 3. Marketing message cannot be resent
        $mkt = SmsMessage::create([
            'purpose' => 'marketing',
            'recipient_hash' => hash('sha256', 'p3'),
            'recipient_masked' => '+1555***3333',
            'template' => 'abandoned_cart',
            'status' => 'failed',
        ]);

        $this->actingAs($admin, 'web')
            ->postJson("/api/v1/admin/messaging/sms/{$mkt->id}/resend")
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'cannot_resend_marketing');
    });

    it('performs CRUD operations on suppressions with audit logs', function () {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $permView = Permission::firstOrCreate(['name' => 'messaging.view']);
        $permManage = Permission::firstOrCreate(['name' => 'messaging.manage']);
        $admin->permissions()->syncWithoutDetaching([$permView->id, $permManage->id]);

        $phone = '+15555557799';
        $phoneHash = PhoneNumber::parse($phone)->hash((string) config('messaging.hash_key', config('app.key')));

        // 1. Store suppression
        $createRes = $this->actingAs($admin, 'web')
            ->postJson('/api/v1/admin/messaging/suppressions', [
                'channel' => 'sms',
                'recipient' => $phone,
                'reason' => 'verbal_staff_request',
            ])
            ->assertStatus(201);

        $suppressionId = $createRes->json('data.id');
        expect(MessageSuppression::where('recipient_hash', $phoneHash)->exists())->toBeTrue();
        expect(AuditLog::where('action', 'messaging.suppression_added')->where('entity_id', $suppressionId)->exists())->toBeTrue();

        // 2. List suppressions
        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/messaging/suppressions')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        // 3. Delete suppression
        $this->actingAs($admin, 'web')
            ->deleteJson("/api/v1/admin/messaging/suppressions/{$suppressionId}")
            ->assertOk();

        expect(MessageSuppression::find($suppressionId))->toBeNull();
        expect(AuditLog::where('action', 'messaging.suppression_removed')->where('entity_id', $suppressionId)->exists())->toBeTrue();
    });
});
