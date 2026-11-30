<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Messaging\OtpChallenge;
use App\Models\Messaging\SmsMessage;
use App\Models\Permission;
use App\Models\User;
use App\Services\Messaging\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('auth.methods', ['password', 'otp']);
    config()->set('messaging.sms.driver', 'null');
});

describe('Phone Management & Step-up Authentication', function () {
    it('attaches a phone to an email-only account without requiring step-up', function () {
        $user = User::factory()->create([
            'email' => 'emailonly@example.com',
            'verified_phone' => null,
            'phone_verified_at' => null,
        ]);

        $newPhone = '+15551112233';

        // 1. Request OTP for new phone
        $reqRes = $this->actingAs($user, 'web')
            ->postJson('/api/v1/account/phone/otp', [
                'purpose' => 'phone_new',
                'phone' => $newPhone,
            ])
            ->assertStatus(202)
            ->assertJsonPath('success', true);

        $challengeId = $reqRes->json('data.challenge_id');

        Artisan::call("e2e:last-otp {$newPhone}");
        $code = trim(Artisan::output());

        // 2. Confirm without step-up password because user has no existing phone
        $this->actingAs($user, 'web')
            ->postJson('/api/v1/account/phone/confirm', [
                'challenge_id' => $challengeId,
                'code' => $code,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_verified_phone', true)
            ->assertJsonPath('data.verified_phone_masked', '+1555***2233');

        $user->refresh();
        expect($user->verified_phone)->toBe('+15551112233')
            ->and($user->phone_verified_at)->not->toBeNull();
    });

    it('rejects phone change when phone is already claimed by another user', function () {
        $otherUser = User::factory()->create([
            'verified_phone' => '+15553334455',
            'phone_verified_at' => now(),
        ]);

        $currentUser = User::factory()->create([
            'verified_phone' => null,
            'phone_verified_at' => null,
        ]);

        $this->actingAs($currentUser, 'web')
            ->postJson('/api/v1/account/phone/otp', [
                'purpose' => 'phone_new',
                'phone' => '+15553334455',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'phone_taken');
    });

    it('changes phone using password step-up, sends security notice to old phone, and logs audit', function () {
        $oldPhone = '+15554445566';
        $newPhone = '+15555556677';

        $user = User::factory()->create([
            'verified_phone' => $oldPhone,
            'phone_verified_at' => now(),
            'password' => Hash::make('secret-password-123'),
        ]);

        // Request OTP for new phone
        $reqRes = $this->actingAs($user, 'web')
            ->postJson('/api/v1/account/phone/otp', [
                'purpose' => 'phone_new',
                'phone' => $newPhone,
            ])
            ->assertStatus(202);

        $challengeId = $reqRes->json('data.challenge_id');

        Artisan::call("e2e:last-otp {$newPhone}");
        $code = trim(Artisan::output());

        // Attempt confirm without step-up: must fail
        $this->actingAs($user, 'web')
            ->postJson('/api/v1/account/phone/confirm', [
                'challenge_id' => $challengeId,
                'code' => $code,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'step_up_required');

        // Confirm with valid current password
        $this->actingAs($user, 'web')
            ->postJson('/api/v1/account/phone/confirm', [
                'challenge_id' => $challengeId,
                'code' => $code,
                'current_password' => 'secret-password-123',
            ])
            ->assertOk()
            ->assertJsonPath('data.verified_phone_masked', '+1555***6677');

        $user->refresh();
        expect($user->verified_phone)->toBe($newPhone);

        // Security notice dispatched to old phone
        $oldHash = PhoneNumber::parse($oldPhone)->hash((string) config('messaging.hash_key', config('app.key')));
        $securityNotice = SmsMessage::where('recipient_hash', $oldHash)
            ->where('purpose', 'security')
            ->where('template', 'security_phone_changed')
            ->first();

        expect($securityNotice)->not->toBeNull();

        // Audit log created
        $audit = AuditLog::where('action', 'user.phone_changed')
            ->where('entity_id', $user->id)
            ->first();

        expect($audit)->not->toBeNull()
            ->and($audit->metadata['old_phone_masked'])->toBe('+1555***5566')
            ->and($audit->metadata['new_phone_masked'])->toBe('+1555***6677');
    });

    it('changes phone using old-phone OTP step-up when user has no password', function () {
        $oldPhone = '+15556667788';
        $newPhone = '+15557778899';

        $user = User::factory()->create([
            'verified_phone' => $oldPhone,
            'phone_verified_at' => now(),
            'password' => null, // OTP-only account
        ]);

        // 1. Request OTP for new phone
        $newReq = $this->actingAs($user, 'web')
            ->postJson('/api/v1/account/phone/otp', [
                'purpose' => 'phone_new',
                'phone' => $newPhone,
            ])
            ->assertStatus(202);

        $newChallengeId = $newReq->json('data.challenge_id');
        Artisan::call("e2e:last-otp {$newPhone}");
        $newCode = trim(Artisan::output());

        // 2. Request OTP for old phone (proof of possession)
        $oldReq = $this->actingAs($user, 'web')
            ->postJson('/api/v1/account/phone/otp', [
                'purpose' => 'phone_old',
            ])
            ->assertStatus(202);

        $oldChallengeId = $oldReq->json('data.challenge_id');
        Artisan::call("e2e:last-otp {$oldPhone}");
        $oldCode = trim(Artisan::output());

        // 3. Confirm phone change using old-phone code as step-up
        $this->actingAs($user, 'web')
            ->postJson('/api/v1/account/phone/confirm', [
                'challenge_id' => $newChallengeId,
                'code' => $newCode,
                'current_phone_code' => $oldCode,
                'old_challenge_id' => $oldChallengeId,
            ])
            ->assertOk()
            ->assertJsonPath('data.verified_phone_masked', '+1555***8899');

        $user->refresh();
        expect($user->verified_phone)->toBe($newPhone);

        // Verify old challenge was consumed
        expect(OtpChallenge::find($oldChallengeId)->consumed_at)->not->toBeNull();
    });

    it('unlinks phone when user has both email and password, and prevents when phone is sole credential', function () {
        // User with ONLY phone
        $phoneOnlyUser = User::factory()->create([
            'email' => null,
            'password' => null,
            'verified_phone' => '+15558889900',
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($phoneOnlyUser, 'web')
            ->deleteJson('/api/v1/account/phone')
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'phone_required');

        // User with email and password
        $this->forgetGuards();
        $userWithEmail = User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make('password123'),
            'verified_phone' => '+15559990011',
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($userWithEmail, 'web')
            ->deleteJson('/api/v1/account/phone')
            ->assertOk()
            ->assertJsonPath('data.has_verified_phone', false)
            ->assertJsonPath('data.verified_phone_masked', null);

        $userWithEmail->refresh();
        expect($userWithEmail->verified_phone)->toBeNull()
            ->and($userWithEmail->phone_verified_at)->toBeNull();

        expect(AuditLog::where('action', 'user.phone_unlinked')->where('entity_id', $userWithEmail->id)->exists())->toBeTrue();
    });

    it('allows OTP-registered user to set credentials with PUT /account/credentials after OTP proof', function () {
        $phone = '+15550007788';
        $user = User::factory()->create([
            'email' => null,
            'password' => null,
            'verified_phone' => $phone,
            'phone_verified_at' => now(),
        ]);

        // Attempt to set password without OTP proof fails
        $this->actingAs($user, 'web')
            ->putJson('/api/v1/account/credentials', [
                'password' => 'new-secret-12345',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'otp_verification_required');

        // Request OTP for current phone
        $reqRes = $this->actingAs($user, 'web')
            ->postJson('/api/v1/account/phone/otp', ['purpose' => 'phone_old'])
            ->assertStatus(202);

        $challengeId = $reqRes->json('data.challenge_id');
        Artisan::call("e2e:last-otp {$phone}");
        $code = trim(Artisan::output());

        // Set password and email using valid OTP challenge
        $this->actingAs($user, 'web')
            ->putJson('/api/v1/account/credentials', [
                'email' => 'addedemail@example.com',
                'password' => 'new-secret-12345',
                'challenge_id' => $challengeId,
                'code' => $code,
            ])
            ->assertOk()
            ->assertJsonPath('data.email', 'addedemail@example.com');

        $user->refresh();
        expect($user->email)->toBe('addedemail@example.com')
            ->and(Hash::check('new-secret-12345', $user->password))->toBeTrue();

        // Verify user can now log in with the new password
        $this->spa()->postJson('/api/v1/auth/login', [
            'email' => 'addedemail@example.com',
            'password' => 'new-secret-12345',
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    });

    it('allows admin to unlink user phone with mandatory reason and audit log', function () {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        $permission = Permission::firstOrCreate(['name' => 'messaging.manage']);
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        $customer = User::factory()->create([
            'verified_phone' => '+15551234567',
            'phone_verified_at' => now(),
        ]);

        // Reason < 10 characters fails validation
        $this->actingAs($admin, 'web')
            ->postJson("/api/v1/admin/users/{$customer->id}/unlink-phone", [
                'reason' => 'Too short',
            ])
            ->assertStatus(422);

        // Valid reason succeeds
        $this->actingAs($admin, 'web')
            ->postJson("/api/v1/admin/users/{$customer->id}/unlink-phone", [
                'reason' => 'Customer reported SIM swap to support desk',
            ])
            ->assertOk()
            ->assertJsonPath('data.has_verified_phone', false);

        $customer->refresh();
        expect($customer->verified_phone)->toBeNull();

        $audit = AuditLog::where('action', 'admin.user.phone_unlinked')
            ->where('entity_id', $customer->id)
            ->first();

        expect($audit)->not->toBeNull()
            ->and($audit->metadata['reason'])->toBe('Customer reported SIM swap to support desk')
            ->and($audit->metadata['old_phone_masked'])->toBe('+1555***4567');
    });
});
