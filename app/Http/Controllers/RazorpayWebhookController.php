<?php

namespace App\Http\Controllers;

use App\Services\RazorpaySettlementService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Razorpay server-to-server events. Register in Razorpay Dashboard:
 *   POST https://devbhoominaturals.com/webhooks/razorpay
 * Events: payment.captured, order.paid, payment.failed
 */
class RazorpayWebhookController extends Controller
{
    public function handle(Request $request, RazorpaySettlementService $settlement): Response
    {
        $secret = trim((string) config('services.razorpay.webhook_secret'));
        if ($secret === '') {
            Log::warning('Razorpay webhook ignored: RAZORPAY_WEBHOOK_SECRET is not set.');

            return response('Webhook secret not configured', 503);
        }

        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $body = $request->getContent();
        $expected = hash_hmac('sha256', $body, $secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            Log::warning('Razorpay webhook rejected: invalid signature.', [
                'ip' => $request->ip(),
            ]);

            return response('Invalid signature', 400);
        }

        $payload = $request->json()->all();
        $event = (string) ($payload['event'] ?? '');

        if (in_array($event, ['payment.captured', 'order.paid'], true)) {
            return $this->handleCaptured($payload, $event, $settlement);
        }

        if ($event === 'payment.failed') {
            return $this->handleFailed($payload, $settlement);
        }

        return response('ignored', 200);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleCaptured(array $payload, string $event, RazorpaySettlementService $settlement): Response
    {
        $order = $settlement->findOrderFromPayload($payload);
        if (! $order) {
            Log::info('Razorpay webhook: no matching local order.', [
                'event' => $event,
                'rzp_order' => data_get($payload, 'payload.payment.entity.order_id') ?: data_get($payload, 'payload.order.entity.id'),
            ]);

            return response('order not found', 200);
        }

        $paymentId = trim((string) (
            data_get($payload, 'payload.payment.entity.id')
            ?: $order->razorpay_payment_id
            ?: ''
        ));
        if ($paymentId === '') {
            $paymentId = trim((string) data_get($payload, 'payload.order.entity.id', 'rzp_'.$order->id));
        }

        $settlement->settleCaptured($order, $paymentId, 'razorpay_webhook:'.$event);

        return response('ok', 200);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleFailed(array $payload, RazorpaySettlementService $settlement): Response
    {
        $order = $settlement->findOrderFromPayload($payload);
        if (! $order) {
            return response('order not found', 200);
        }

        $entity = data_get($payload, 'payload.payment.entity');
        $entity = is_array($entity) ? $entity : [];
        $error = is_array($entity['error'] ?? null) ? $entity['error'] : [];
        $reason = trim((string) ($error['description'] ?? $error['reason'] ?? $entity['error_description'] ?? ''));

        $settlement->recordFailedAttempt(
            $order,
            $reason,
            isset($entity['id']) ? (string) $entity['id'] : null
        );

        return response('ok', 200);
    }
}
