<?php

namespace Tests\Feature\Ops;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Mail\TestEmail;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Models\User;
use App\Services\Payments\ZarinPalPaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class PaymentGatewayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'shop.payment.gateways.zarinpal.enabled' => true,
            'shop.payment.gateways.zarinpal.merchant_id' => '11111111-2222-3333-4444-555555555555',
            'shop.payment.gateways.zarinpal.sandbox' => false,
            'shop.payment.gateways.zarinpal.currency' => 'IRT',
        ]);
    }

    public function test_zarinpal_initiate_success(): void
    {
        Http::fake([
            'https://payment.zarinpal.com/pg/v4/payment/request.json' => Http::response([
                'data' => [
                    'code' => 100,
                    'message' => 'Success',
                    'authority' => 'A00000000000000000000000000000123456',
                    'fee_type' => 'Merchant',
                    'fee' => 0,
                ],
                'errors' => [],
            ], 200),
        ]);

        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'grand_total' => 500000,
        ]);
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'amount' => 500000, // 500,000 IRR = 50,000 Toman
            'gateway' => 'zarinpal',
        ]);

        $gateway = new ZarinPalPaymentGateway();
        $result = $gateway->initiate($payment);

        $this->assertEquals('A00000000000000000000000000000123456', $result['gateway_reference']);
        $this->assertEquals('https://www.zarinpal.com/pg/StartPay/A00000000000000000000000000000123456', $result['redirect']['url']);
        $this->assertEquals('GET', $result['redirect']['method']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://payment.zarinpal.com/pg/v4/payment/request.json'
                && $request['amount'] === 50000 // Toman when currency=IRT
                && $request['merchant_id'] === '11111111-2222-3333-4444-555555555555';
        });
    }

    public function test_zarinpal_initiate_failure_throws_exception(): void
    {
        Http::fake([
            'https://payment.zarinpal.com/pg/v4/payment/request.json' => Http::response([
                'data' => [
                    'code' => -9,
                    'message' => 'Validation error',
                ],
                'errors' => [],
            ], 200),
        ]);

        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'gateway' => 'zarinpal',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Validation error in parameters sent to the payment gateway.');

        $gateway = new ZarinPalPaymentGateway();
        $gateway->initiate($payment);
    }

    public function test_zarinpal_verify_canceled_by_user_skips_http(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'gateway' => 'zarinpal',
            'gateway_reference' => 'A00000000000000000000000000000123456',
        ]);

        $gateway = new ZarinPalPaymentGateway();
        $result = $gateway->verify($payment, [
            'Status' => 'NOK',
            'Authority' => 'A00000000000000000000000000000123456',
        ]);

        $this->assertEquals('cancelled', $result['status']);
        $this->assertEquals('A00000000000000000000000000000123456', $result['gateway_reference']);
        Http::assertNothingSent();
    }

    public function test_zarinpal_verify_success(): void
    {
        Http::fake([
            'https://payment.zarinpal.com/pg/v4/payment/verify.json' => Http::response([
                'data' => [
                    'code' => 100,
                    'message' => 'Verified',
                    'card_pan' => '502229******1234',
                    'ref_id' => 123456789,
                ],
                'errors' => [],
            ], 200),
        ]);

        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'amount' => 500000, // 50,000 Toman
            'gateway' => 'zarinpal',
            'gateway_reference' => 'A00000000000000000000000000000123456',
        ]);

        $gateway = new ZarinPalPaymentGateway();
        $result = $gateway->verify($payment, [
            'Status' => 'OK',
            'Authority' => 'A00000000000000000000000000000123456',
        ]);

        $this->assertEquals('successful', $result['status']);
        $this->assertEquals('123456789', $result['gateway_reference']);
        $this->assertEquals('****1234', $result['meta']['card_pan']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://payment.zarinpal.com/pg/v4/payment/verify.json'
                && $request['amount'] === 50000 // Toman when currency=IRT
                && $request['authority'] === 'A00000000000000000000000000000123456';
        });
    }

    public function test_zarinpal_verify_declined_by_bank(): void
    {
        Http::fake([
            'https://payment.zarinpal.com/pg/v4/payment/verify.json' => Http::response([
                'data' => [
                    'code' => -51,
                    'message' => 'Payment failed',
                ],
                'errors' => [],
            ], 200),
        ]);

        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'amount' => 500000,
            'gateway' => 'zarinpal',
            'gateway_reference' => 'A00000000000000000000000000000123456',
        ]);

        $gateway = new ZarinPalPaymentGateway();
        $result = $gateway->verify($payment, [
            'Status' => 'OK',
            'Authority' => 'A00000000000000000000000000000123456',
        ]);

        $this->assertEquals('failed', $result['status']);
        $this->assertStringContainsString('failed', $result['meta']['message']);
    }

    public function test_reconcile_payments_command_settles_unreconciled_payment(): void
    {
        Http::fake([
            'https://payment.zarinpal.com/pg/v4/payment/verify.json' => Http::response([
                'data' => [
                    'code' => 100,
                    'message' => 'Verified',
                    'card_pan' => '603799******9876',
                    'ref_id' => 987654321,
                ],
                'errors' => [],
            ], 200),
        ]);

        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::AwaitingPayment,
            'grand_total' => 1000000,
        ]);

        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'gateway' => 'zarinpal',
            'status' => PaymentStatus::Pending,
            'amount' => 1000000,
            'gateway_reference' => 'A00000000000000000000000000000999999',
            'created_at' => now()->subMinutes(15),
            'updated_at' => now()->subMinutes(15),
        ]);

        $this->artisan('payments:reconcile --minutes=10')
            ->assertSuccessful();

        $payment->refresh();
        $this->assertEquals(PaymentStatus::Successful, $payment->status);
        $this->assertNotNull($payment->paid_at);

        $transaction = $payment->transactions()->latest('id')->first();
        $this->assertNotNull($transaction);
        $this->assertEquals('987654321', $transaction->meta['ref_id']);
        $this->assertEquals('****9876', $transaction->meta['card_pan']);

        $order->refresh();
        $this->assertEquals(OrderStatus::Paid, $order->status);
    }

    public function test_reconcile_payments_command_flags_refund_for_cancelled_order(): void
    {
        Http::fake([
            'https://payment.zarinpal.com/pg/v4/payment/verify.json' => Http::response([
                'data' => [
                    'code' => 100,
                    'message' => 'Verified',
                    'card_pan' => '603799******9876',
                    'ref_id' => 987654321,
                ],
                'errors' => [],
            ], 200),
        ]);

        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::Cancelled,
            'grand_total' => 1000000,
        ]);

        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'gateway' => 'zarinpal',
            'status' => PaymentStatus::Pending,
            'amount' => 1000000,
            'gateway_reference' => 'A00000000000000000000000000000999999',
            'created_at' => now()->subMinutes(15),
            'updated_at' => now()->subMinutes(15),
        ]);

        $this->artisan('payments:reconcile --minutes=10')
            ->assertSuccessful();

        $payment->refresh();
        $this->assertEquals(PaymentStatus::Successful, $payment->status);
        $this->assertTrue((bool) $payment->requires_refund);

        $order->refresh();
        $this->assertEquals(OrderStatus::Cancelled, $order->status);
    }

    public function test_reconcile_payments_command_ignores_recent_payments(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::AwaitingPayment,
        ]);

        $payment = Payment::factory()->create([
            'order_id' => $order->id,
            'gateway' => 'zarinpal',
            'status' => PaymentStatus::Pending,
            'gateway_reference' => 'A00000000000000000000000000000888888',
            'created_at' => now()->subMinutes(3), // only 3 minutes old
            'updated_at' => now()->subMinutes(3),
        ]);

        $this->artisan('payments:reconcile --minutes=10')
            ->assertSuccessful();

        $payment->refresh();
        $this->assertEquals(PaymentStatus::Pending, $payment->status);
        Http::assertNothingSent();
    }

    public function test_mail_test_command_validates_email(): void
    {
        $this->artisan('mail:test not-an-email')
            ->assertFailed()
            ->expectsOutputToContain('The provided email address format is invalid.');
    }

    public function test_mail_test_command_sends_email(): void
    {
        Mail::fake();

        $this->artisan('mail:test admin@example.com --subject="Test Email"')
            ->assertSuccessful()
            ->expectsOutputToContain('Test email sent successfully');

        Mail::assertSent(TestEmail::class);
    }
}
