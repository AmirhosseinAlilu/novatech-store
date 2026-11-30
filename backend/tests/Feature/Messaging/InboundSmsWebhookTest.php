<?php

use App\Models\Messaging\MessageSuppression;
use App\Services\Messaging\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('messaging.webhook_secret', 'correct-secret-12345');
});

describe('Inbound SMS Webhook (STOP handler)', function () {
    it('rejects webhooks with invalid or missing secret with 401', function () {
        $this->postJson('/api/v1/webhooks/sms/inbound/twilio/wrong-secret', [
            'from' => '+15551112233',
            'message' => 'STOP',
        ])
            ->assertStatus(401)
            ->assertJsonPath('errors.0.code', 'invalid_secret');
    });

    it('processes STOP and UNSUBSCRIBE keywords and adds recipient suppression', function () {
        $phone = '+15559998877';
        $phoneHash = PhoneNumber::parse($phone)->hash((string) config('messaging.hash_key', config('app.key')));

        expect(MessageSuppression::where('channel', 'sms')->where('recipient_hash', $phoneHash)->exists())->toBeFalse();

        // 1. Standard English "STOP"
        $this->postJson('/api/v1/webhooks/sms/inbound/twilio/correct-secret-12345', [
            'from' => $phone,
            'message' => 'STOP',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'received');

        expect(MessageSuppression::where('channel', 'sms')->where('recipient_hash', $phoneHash)->exists())->toBeTrue();

        // Remove suppression to test "UNSUBSCRIBE"
        MessageSuppression::where('recipient_hash', $phoneHash)->delete();

        // 2. English "UNSUBSCRIBE"
        $this->postJson('/api/v1/webhooks/sms/inbound/kavenegar/correct-secret-12345', [
            'from' => $phone,
            'message' => 'UNSUBSCRIBE',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'received');

        expect(MessageSuppression::where('channel', 'sms')->where('recipient_hash', $phoneHash)->exists())->toBeTrue();
    });

    it('gracefully acknowledges non-STOP messages without throwing errors', function () {
        $phone = '+15557776655';
        $phoneHash = PhoneNumber::parse($phone)->hash((string) config('messaging.hash_key', config('app.key')));

        $this->postJson('/api/v1/webhooks/sms/inbound/twilio/correct-secret-12345', [
            'from' => $phone,
            'message' => 'Hi, when will my order ship?',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'received');

        // Did not suppress
        expect(MessageSuppression::where('recipient_hash', $phoneHash)->exists())->toBeFalse();
    });
});
