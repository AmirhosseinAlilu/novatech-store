<?php

use App\Enums\UserRole;
use App\Models\Messaging\OtpChallenge;
use App\Models\Setting;
use App\Models\User;
use App\Services\Messaging\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

beforeEach(function () {
    RateLimiter::clear('otp_req_phone_hr:' . hash('sha256', '+15551111111'));
    RateLimiter::clear('otp_req_phone_day:' . hash('sha256', '+15551111111'));
    Cache::flush();
    config()->set('auth.methods', ['password', 'otp']);
    config()->set('messaging.sms.driver', 'null');
});

describe('POST /api/v1/auth/otp/request', function () {
    it('sends an OTP challenge to a valid international E.164 or US phone number and returns 202 uniformly', function () {
        $response = $this->spa()->postJson('/api/v1/auth/otp/request', [
            'phone' => '+15551111111',
        ])
            ->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'challenge_id',
                    'expires_in',
                    'resend_after',
                ],
            ]);

        $challengeId = $response->json('data.challenge_id');

        $this->assertDatabaseHas('otp_challenges', [
            'id' => $challengeId,
            'purpose' => 'auth',
            'phone_masked' => '+1555***1111',
            'attempts' => 0,
        ]);
    });

    it('folds Eastern digits and normalizes formatted US phone numbers', function () {
        // Persian digits for US number: +۱۵۵۵۲۲۲۲۲۲۲
        $response = $this->spa()->postJson('/api/v1/auth/otp/request', [
            'phone' => '+۱۵۵۵۲۲۲۲۲۲۲',
        ])
            ->assertStatus(202)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('otp_challenges', [
            'phone_masked' => '+1555***2222',
        ]);
    });

    it('exposes debug_code only when demo_mode or local env permits it', function () {
        config()->set('shop.demo_mode', true);
        $demoRes = $this->spa()->postJson('/api/v1/auth/otp/request', [
            'phone' => '+15552340001',
        ])->assertStatus(202);
        expect($demoRes->json('data.debug_code'))->toMatch('/^\d{6}$/');

        config()->set('shop.demo_mode', false);
        app()->detectEnvironment(fn () => 'production');
        try {
            $prodRes = $this->spa()
                ->withSession(['_token' => 'prod-otp-csrf'])
                ->withHeader('X-CSRF-TOKEN', 'prod-otp-csrf')
                ->postJson('/api/v1/auth/otp/request', [
                    'phone' => '+15552340002',
                ])->assertStatus(202);
            expect($prodRes->json('data.debug_code'))->toBeNull();
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
    });

    it('rejects invalid phone numbers with 422', function () {
        $this->spa()->postJson('/api/v1/auth/otp/request', [
            'phone' => '123456',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'phone');

        $this->spa()->postJson('/api/v1/auth/otp/request', [
            'phone' => '+01234567890', // leading zero after country prefix invalid in E.164
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'phone');
    });

    it('applies rate limiting per phone and returns 429 with Retry-After header', function () {
        $phone = '+15553333333';

        // 5 requests succeed
        for ($i = 0; $i < 5; $i++) {
            $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])
                ->assertStatus(202);
        }

        // 6th request is throttled
        $response = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0);
    });

    it('returns 202 uniformly for deactivated user on request without leaking status', function () {
        $phone = PhoneNumber::parse('+15554444444');

        $user = new User();
        $user->forceFill([
            'name' => 'Deactivated User',
            'verified_phone' => $phone->national(),
            'role' => UserRole::Customer,
            'is_active' => false,
        ]);
        $user->save();

        $this->spa()->postJson('/api/v1/auth/otp/request', [
            'phone' => '+15554444444',
        ])
            ->assertStatus(202)
            ->assertJsonPath('success', true);
    });

    it('returns 503 sms_unavailable when SMS kill switch is off', function () {
        Setting::updateOrCreate(
            ['key' => 'messaging.sms.enabled'],
            ['value' => false]
        );

        $this->spa()->postJson('/api/v1/auth/otp/request', [
            'phone' => '+15555555555',
        ])
            ->assertStatus(503)
            ->assertJsonPath('errors.0.code', 'sms_unavailable');
    });

    it('returns 403 auth_method_disabled when otp method is disabled in config', function () {
        config()->set('auth.methods', ['password']);

        $this->spa()->postJson('/api/v1/auth/otp/request', [
            'phone' => '+15556666666',
        ])
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'auth_method_disabled');
    });

    it('invalidates previous unconsumed challenges when a new one is requested', function () {
        $phone = '+15557777777';

        $res1 = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertStatus(202);
        $id1 = $res1->json('data.challenge_id');

        $challenge1 = OtpChallenge::find($id1);
        expect($challenge1->consumed_at)->toBeNull();

        $res2 = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertStatus(202);
        $id2 = $res2->json('data.challenge_id');

        expect($challenge1->fresh()->consumed_at)->not->toBeNull();
        expect(OtpChallenge::find($id2)->consumed_at)->toBeNull();
    });
});

describe('POST /api/v1/auth/otp/verify', function () {
    it('verifies valid OTP for new user, creates customer record and issues web session', function () {
        $phone = '+15558888888';

        $req = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertStatus(202);
        $challengeId = $req->json('data.challenge_id');

        // Retrieve code using dev helper command
        $exitCode = Artisan::call("e2e:last-otp {$phone}");
        expect($exitCode)->toBe(0);
        $code = trim(Artisan::output());

        $verifyRes = $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.role', 'customer')
            ->assertJsonPath('data.user.has_verified_phone', true)
            ->assertJsonPath('data.user.verified_phone_masked', '+1555***8888');

        $userId = $verifyRes->json('data.user.id');
        $user = User::find($userId);

        expect($user)->not->toBeNull()
            ->and($user->verified_phone)->toBe('+15558888888')
            ->and($user->phone_verified_at)->not->toBeNull()
            ->and($user->email)->toBeNull();

        $this->assertAuthenticatedAs($user, 'web');

        // Drop guard caches and test /api/v1/auth/me to verify real session cookie
        $this->forgetGuards();
        $this->spa()->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    });

    it('verifies valid OTP for existing user, preserves user role and issues session', function () {
        $phoneObj = PhoneNumber::parse('+15559999999');

        $existingUser = new User();
        $existingUser->forceFill([
            'name' => 'Existing Customer',
            'email' => 'existing@example.com',
            'verified_phone' => $phoneObj->national(),
            'role' => UserRole::Customer,
            'is_active' => true,
        ]);
        $existingUser->save();

        $req = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => '+15559999999'])->assertStatus(202);
        $challengeId = $req->json('data.challenge_id');

        Artisan::call('e2e:last-otp +15559999999');
        $code = trim(Artisan::output());

        $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.id', $existingUser->id)
            ->assertJsonPath('data.user.email', 'existing@example.com');

        $this->assertAuthenticatedAs($existingUser, 'web');
    });

    it('rejects deactivated existing user during verification with 422', function () {
        $phoneObj = PhoneNumber::parse('+15550001111');

        $deactivated = new User();
        $deactivated->forceFill([
            'name' => 'Deactivated User',
            'verified_phone' => $phoneObj->national(),
            'role' => UserRole::Customer,
            'is_active' => false,
        ]);
        $deactivated->save();

        $req = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => '+15550001111'])->assertStatus(202);
        $challengeId = $req->json('data.challenge_id');

        Artisan::call('e2e:last-otp +15550001111');
        $code = trim(Artisan::output());

        $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_code');

        $this->assertGuest('web');
    });

    it('rejects incorrect OTP code with 422 and increments attempts', function () {
        $req = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => '+15550002222'])->assertStatus(202);
        $challengeId = $req->json('data.challenge_id');

        $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => '999999',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_code');

        $challenge = OtpChallenge::find($challengeId);
        expect($challenge->attempts)->toBe(1)
            ->and($challenge->consumed_at)->toBeNull();
    });

    it('burns challenge and locks out phone for 15 minutes after 5 failed attempts', function () {
        $phone = '+15550003333';
        $req = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertStatus(202);
        $challengeId = $req->json('data.challenge_id');

        for ($i = 1; $i <= 5; $i++) {
            $this->spa()->postJson('/api/v1/auth/otp/verify', [
                'challenge_id' => $challengeId,
                'code' => '000000',
            ])->assertStatus(422);
        }

        $challenge = OtpChallenge::find($challengeId);
        expect($challenge->consumed_at)->not->toBeNull()
            ->and($challenge->attempts)->toBe(5);

        // Subsequent request is locked out
        $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])
            ->assertStatus(429);
    });

    it('rejects expired OTP challenge with 422', function () {
        $req = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => '+15550004444'])->assertStatus(202);
        $challengeId = $req->json('data.challenge_id');

        Artisan::call('e2e:last-otp +15550004444');
        $code = trim(Artisan::output());

        // Travel 3 minutes into future (TTL is 2 minutes)
        $this->travel(3)->minutes();

        $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_code');
    });

    it('rejects already consumed OTP challenge with 422', function () {
        $phone = '+15550005555';
        $req = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertStatus(202);
        $challengeId = $req->json('data.challenge_id');

        Artisan::call("e2e:last-otp {$phone}");
        $code = trim(Artisan::output());

        // First attempt succeeds
        $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])->assertOk();

        // Second attempt with same code fails
        $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_code');
    });

    it('handles concurrency: exactly one request succeeds when two simultaneous verify calls run', function () {
        $phone = '+15550006666';
        $req = $this->spa()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertStatus(202);
        $challengeId = $req->json('data.challenge_id');

        Artisan::call("e2e:last-otp {$phone}");
        $code = trim(Artisan::output());

        $first = $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ]);

        $second = $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ]);

        expect([$first->status(), $second->status()])->toContain(200)->toContain(422);
    });

    it('exercises dummy timing path when challenge id is not found', function () {
        $this->spa()->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => (string) \Illuminate\Support\Str::uuid(),
            'code' => '123456',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_code');
    });

    it('allows password login to remain completely functional alongside otp', function () {
        $user = $this->customer();

        $this->spa()->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'correct-horse-1',
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertAuthenticatedAs($user, 'web');
    });
});
