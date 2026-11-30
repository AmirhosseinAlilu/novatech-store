<?php

use App\Models\Messaging\CommunicationConsent;
use App\Models\Messaging\CommunicationPreference;
use App\Models\Messaging\MessageSuppression;
use App\Models\Orders\Order;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Messaging\ConsentService;
use App\Services\Messaging\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('Consent Ledger & Customer Communication Preferences', function () {
    it('appends immutable ledger entries on consent updates', function () {
        $user = User::factory()->create([
            'verified_phone' => '+15551112233',
        ]);

        // First action: grant consent
        ConsentService::record(
            channel: 'sms',
            purpose: 'marketing',
            granted: true,
            source: 'registration',
            user: $user
        );

        expect(CommunicationConsent::count())->toBe(1);

        // Second action: revoke consent
        ConsentService::record(
            channel: 'sms',
            purpose: 'marketing',
            granted: false,
            source: 'account_settings',
            user: $user
        );

        expect(CommunicationConsent::count())->toBe(2);

        $first = CommunicationConsent::first();
        $last = CommunicationConsent::latest('id')->first();

        expect($first->status)->toBe('granted')
            ->and($first->source)->toBe('registration')
            ->and($last->status)->toBe('revoked')
            ->and($last->source)->toBe('account_settings');
    });

    it('upserts current preferences state per user, channel, and purpose', function () {
        $user = User::factory()->create();

        ConsentService::record('sms', 'marketing', true, 'checkout', $user);

        $pref = CommunicationPreference::where('user_id', $user->id)
            ->where('channel', 'sms')
            ->where('purpose', 'marketing')
            ->first();

        expect($pref)->not->toBeNull()
            ->and($pref->granted)->toBeTrue();

        // Update preference to false
        ConsentService::record('sms', 'marketing', false, 'profile', $user);

        expect(CommunicationPreference::where('user_id', $user->id)->count())->toBe(1)
            ->and($pref->fresh()->granted)->toBeFalse();
    });

    it('adds suppression on opt-out and removes suppression on resubscribe', function () {
        $phone = '+15553334455';
        $user = User::factory()->create(['verified_phone' => $phone]);

        $phoneHash = PhoneNumber::parse($phone)->hash((string) config('messaging.hash_key', config('app.key')));

        // Revoke marketing: creates suppression
        ConsentService::record('sms', 'marketing', false, 'account_settings', $user);

        $suppression = MessageSuppression::where('channel', 'sms')
            ->where('recipient_hash', $phoneHash)
            ->first();

        expect($suppression)->not->toBeNull();

        // Re-grant marketing: removes suppression
        ConsentService::record('sms', 'marketing', true, 'account_settings', $user);

        expect(MessageSuppression::where('channel', 'sms')->where('recipient_hash', $phoneHash)->exists())->toBeFalse();
    });

    it('reads and updates preferences via /api/v1/account/preferences endpoints', function () {
        $user = User::factory()->create();

        // 1. GET preferences returns complete matrix
        $res = $this->actingAs($user, 'web')
            ->getJson('/api/v1/account/preferences')
            ->assertOk()
            ->assertJsonPath('success', true);

        $prefs = $res->json('data.preferences');
        expect($prefs)->toBeArray()->toHaveCount(5);

        // Transactional and security are read_only
        $smsTx = collect($prefs)->firstWhere('purpose', 'transactional');
        expect($smsTx['read_only'])->toBeTrue()
            ->and($smsTx['granted'])->toBeTrue();

        // 2. PUT preferences updates writable marketing purpose
        $this->actingAs($user, 'web')
            ->putJson('/api/v1/account/preferences', [
                'preferences' => [
                    ['channel' => 'sms', 'purpose' => 'marketing', 'granted' => true],
                    ['channel' => 'email', 'purpose' => 'marketing', 'granted' => true],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        expect(CommunicationPreference::where('user_id', $user->id)->where('granted', true)->count())->toBe(2);
    });

    it('records consent during user registration when marketing_consent checkbox is checked', function () {
        $this->spa()->postJson('/api/v1/auth/register', [
            'name' => 'Consent Sign Up',
            'email' => 'consent-reg@example.com',
            'password' => 'secret-horse-123',
            'password_confirmation' => 'secret-horse-123',
            'marketing_consent' => true,
        ])->assertCreated();

        $user = User::where('email', 'consent-reg@example.com')->first();
        expect($user)->not->toBeNull();

        $consent = CommunicationConsent::where('user_id', $user->id)
            ->where('channel', 'email')
            ->where('purpose', 'marketing')
            ->where('status', 'granted')
            ->where('source', 'registration')
            ->first();

        expect($consent)->not->toBeNull();
    });
});
