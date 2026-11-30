<?php

use App\Services\Integrations\WebhookSigner;

it('verifies all signature test vectors in signature-test-vectors.json', function () {
    $vectorsPath = base_path('../docs/integrations/signature-test-vectors.json');
    expect(file_exists($vectorsPath))->toBeTrue();

    $data = json_decode(file_get_contents($vectorsPath), true);
    expect($data['vectors'])->not->toBeEmpty();

    foreach ($data['vectors'] as $vector) {
        $result = WebhookSigner::verify(
            $vector['payload'],
            $vector['header'],
            $vector['secret_used'],
            $vector['current_time']
        );

        expect($result['valid'])->toBe(
            $vector['expected_valid'],
            "Vector '{$vector['name']}' did not produce expected validity."
        );
    }
});

it('generates dual v1 signatures when previous secret is provided for grace rotation', function () {
    $secret = 'whsec_primary1234567890123456789012';
    $previousSecret = 'whsec_previous123456789012345678901';
    $body = '{"event":"test"}';
    $timestamp = 1700000000;

    $header = WebhookSigner::sign($body, $timestamp, $secret, $previousSecret);

    expect($header)->toContain('t=1700000000')
        ->and(substr_count($header, 'v1='))->toBe(2);

    // Both secrets successfully verify against the generated header
    $verifyPrimary = WebhookSigner::verify($body, $header, $secret, 1700000010);
    $verifyPrevious = WebhookSigner::verify($body, $header, $previousSecret, 1700000010);

    expect($verifyPrimary['valid'])->toBeTrue()
        ->and($verifyPrevious['valid'])->toBeTrue();
});
