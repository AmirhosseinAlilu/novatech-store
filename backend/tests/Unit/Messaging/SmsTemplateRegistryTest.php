<?php

use App\Services\Messaging\SmsTemplateRegistry;

it('renders built-in templates with required parameters and estimates segments', function () {
    $registry = new SmsTemplateRegistry();

    // 1. auth_otp
    $otpText = $registry->render('auth_otp', ['code' => '123456']);
    expect($otpText)->toContain('123456');
    expect($registry->estimateSegments($otpText))->toBe(1);

    // 2. order_paid
    $paidText = $registry->render('order_paid', ['number' => 'ORD-1001']);
    expect($paidText)->toContain('ORD-1001');

    // 3. order_shipped
    $shippedText = $registry->render('order_shipped', ['number' => 'ORD-1001', 'tracking' => 'TRK-999']);
    expect($shippedText)->toContain('ORD-1001');
    expect($shippedText)->toContain('TRK-999');

    // 4. security_phone_changed
    $secText = $registry->render('security_phone_changed', []);
    expect($secText)->toContain('phone number');

    // 5. abandoned_cart
    $cartText = $registry->render('abandoned_cart', ['name' => 'Alex', 'url' => 'https://shop.example.com/cart']);
    expect($cartText)->toContain('https://shop.example.com/cart');
    expect($cartText)->toContain('STOP');

    // 6. stock_available
    $stockText = $registry->render('stock_available', ['product' => 'Running Shoes', 'url' => 'https://shop.example.com/p/1']);
    expect($stockText)->toContain('Running Shoes');
});

it('throws exception when required parameters are missing', function () {
    $registry = new SmsTemplateRegistry();
    $registry->render('auth_otp', []);
})->throws(InvalidArgumentException::class);

it('rejects text exceeding 3 segments', function () {
    $registry = new SmsTemplateRegistry();
    $hugeText = str_repeat('Very long SMS segment testing limit message ', 15);
    $registry->assertUnderMaxSegments($hugeText);
})->throws(InvalidArgumentException::class);
