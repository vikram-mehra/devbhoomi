<?php

namespace Tests\Unit\Payment;

use Tests\TestCase;

class RazorpayWebhookTest extends TestCase
{
    public function test_missing_secret_returns_503(): void
    {
        config(['services.razorpay.webhook_secret' => '']);

        $response = $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['event' => 'payment.captured']));

        $response->assertStatus(503);
    }

    public function test_invalid_signature_returns_400(): void
    {
        config(['services.razorpay.webhook_secret' => 'whsec_test']);

        $response = $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => 'invalid',
        ], json_encode(['event' => 'payment.captured']));

        $response->assertStatus(400);
    }

    public function test_valid_signature_unknown_order_is_acknowledged(): void
    {
        config(['services.razorpay.webhook_secret' => 'whsec_test']);
        $body = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_test',
                        'order_id' => 'order_missing',
                    ],
                ],
            ],
        ]);
        $sig = hash_hmac('sha256', $body, 'whsec_test');

        $response = $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $sig,
        ], $body);

        $response->assertStatus(200);
        $response->assertSee('order not found');

        $logFile = storage_path('logs/razorpay-'.now()->format('Y-m-d').'.log');
        $this->assertFileExists($logFile);
        $this->assertStringContainsString('Razorpay webhook received', (string) file_get_contents($logFile));
    }
}
