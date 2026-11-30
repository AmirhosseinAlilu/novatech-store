<?php

use App\Models\Messaging\MessageSuppression;
use App\Models\User;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\UnsubscribeToken;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('Public Unsubscribe & RFC 8058 One-Click', function () {
    it('generates, verifies, and parses HMAC signed tokens', function () {
        $channel = 'sms';
        $recipientHash = hash('sha256', 'recipient-12345');

        $token = UnsubscribeToken::generate($channel, $recipientHash, 3600);
        expect($token)->toBeString();

        $parsed = UnsubscribeToken::parse($token);
        expect($parsed)->not->toBeNull()
            ->and($parsed['channel'])->toBe($channel)
            ->and($parsed['recipient_hash'])->toBe($recipientHash);
    });

    it('rejects tampered or forged tokens', function () {
        $token = UnsubscribeToken::generate('sms', hash('sha256', 'sample'), 3600);
        $tampered = $token . 'forged';

        expect(UnsubscribeToken::parse($tampered))->toBeNull();
    });

    it('rejects expired tokens', function () {
        // Token expired 10 seconds ago
        $token = UnsubscribeToken::generate('sms', hash('sha256', 'expired'), -10);

        expect(UnsubscribeToken::parse($token))->toBeNull();
    });

    it('returns status payload on GET /api/v1/unsubscribe/{token}', function () {
        $phone = PhoneNumber::parse('+15551115599');
        $phoneHash = $phone->hash((string) config('messaging.hash_key', config('app.key')));

        $user = User::factory()->create([
            'verified_phone' => $phone->national(),
            'phone_verified_at' => now(),
        ]);

        $token = UnsubscribeToken::generate('sms', $phoneHash, 3600);

        $this->getJson("/api/v1/unsubscribe/{$token}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.channel', 'sms')
            ->assertJsonPath('data.recipient_masked', '+1555***5599')
            ->assertJsonPath('data.is_unsubscribed', false);
    });

    it('confirms unsubscribe on POST /api/v1/unsubscribe/{token} and adds suppression', function () {
        $phone = PhoneNumber::parse('+15551116600');
        $phoneHash = $phone->hash((string) config('messaging.hash_key', config('app.key')));

        $user = User::factory()->create([
            'verified_phone' => $phone->national(),
            'phone_verified_at' => now(),
        ]);

        $token = UnsubscribeToken::generate('sms', $phoneHash, 3600);

        $this->postJson("/api/v1/unsubscribe/{$token}")
            ->assertOk()
            ->assertJsonPath('data.status', 'unsubscribed');

        expect(MessageSuppression::where('channel', 'sms')->where('recipient_hash', $phoneHash)->exists())->toBeTrue();
    });

    it('executes RFC 8058 one-click unsubscribe on POST /api/v1/unsubscribe/{token}/one-click', function () {
        $email = 'rfc8058@example.com';
        $emailHash = hash_hmac('sha256', "email:{$email}", (string) config('messaging.hash_key', config('app.key')));

        $token = UnsubscribeToken::generate('email', $emailHash, 3600);

        $this->postJson("/api/v1/unsubscribe/{$token}/one-click")
            ->assertOk()
            ->assertJsonPath('data.status', 'unsubscribed')
            ->assertJsonPath('data.channel', 'email');

        expect(MessageSuppression::where('channel', 'email')->where('recipient_hash', $emailHash)->exists())->toBeTrue();
    });
});
