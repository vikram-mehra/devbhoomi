<?php

namespace App\Http\Controllers;

use App\Services\RazorpaySettlementService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * Razorpay server-to-server events. Register in Razorpay Dashboard:
 *   POST https://devbhoominaturals.com/webhooks/razorpay
 * Events: payment.captured, order.paid, payment.failed
 *
 * Every call is written to storage/logs/razorpay-YYYY-MM-DD.log.
 */
class RazorpayWebhookController extends Controller
{
    public function handle(Request $request, RazorpaySettlementService $settlement): Response
    {
        $log = Log::channel('razorpay');
        $body = $request->getContent();
        $payload = json_decode($body, true);
        $payload = is_array($payload) ? $payload : [];
        $event = (string) ($payload['event'] ?? '');
        $context = $this->payloadContext($request, $payload, $event);

        $log->info('Razorpay webhook received.', $context);

        $secret = trim((string) config('services.razorpay.webhook_secret'));
        if ($secret === '') {
            $log->warning('Razorpay webhook ignored: RAZORPAY_WEBHOOK_SECRET is not set.', $context);

            return response('Webhook secret not configured', 503);
        }

        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $expected = hash_hmac('sha256', $body, $secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            $log->warning('Razorpay webhook rejected: invalid signature.', $context + [
                'has_signature' => $signature !== '',
            ]);

            return response('Invalid signature', 400);
        }

        try {
            if (in_array($event, ['payment.captured', 'order.paid'], true)) {
                return $this->handleCaptured($payload, $event, $settlement, $log, $context);
            }

            if ($event === 'payment.failed') {
                return $this->handleFailed($payload, $settlement, $log, $context);
            }

            $log->info('Razorpay webhook ignored: unhandled event.', $context);

            return response('ignored', 200);
        } catch (\Throwable $e) {
            $log->error('Razorpay webhook failed.', $context + [
                'error' => $e->getMessage(),
            ]);
            report($e);

            return response('error', 500);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $context
     */
    protected function handleCaptured(
        array $payload,
        string $event,
        RazorpaySettlementService $settlement,
        LoggerInterface $log,
        array $context
    ): Response {
        $order = $settlement->findOrderFromPayload($payload);
        if (! $order) {
            $log->info('Razorpay webhook: no matching local order.', $context);

            return response('order not found', 200);
        }

        $context['order_id'] = $order->id;
        $context['order_number'] = $order->order_number;
        $context['payment_status'] = $order->payment_status;

        $paymentId = trim((string) (
            data_get($payload, 'payload.payment.entity.id')
            ?: $order->razorpay_payment_id
            ?: ''
        ));
        if ($paymentId === '') {
            $paymentId = trim((string) data_get($payload, 'payload.order.entity.id', 'rzp_'.$order->id));
        }

        $newlyPaid = $settlement->settleCaptured($order, $paymentId, 'razorpay_webhook:'.$event);

        $log->info('Razorpay webhook capture handled.', $context + [
            'payment_id' => $paymentId,
            'newly_paid' => $newlyPaid,
        ]);

        return response('ok', 200);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $context
     */
    protected function handleFailed(
        array $payload,
        RazorpaySettlementService $settlement,
        LoggerInterface $log,
        array $context
    ): Response {
        $order = $settlement->findOrderFromPayload($payload);
        if (! $order) {
            $log->info('Razorpay webhook failed-event: no matching local order.', $context);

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

        $log->info('Razorpay webhook payment.failed recorded.', $context + [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'reason' => $reason,
        ]);

        return response('ok', 200);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function payloadContext(Request $request, array $payload, string $event): array
    {
        return [
            'event' => $event !== '' ? $event : null,
            'event_id' => $payload['id'] ?? null,
            'ip' => $request->ip(),
            'payment_id' => data_get($payload, 'payload.payment.entity.id'),
            'rzp_order_id' => data_get($payload, 'payload.payment.entity.order_id')
                ?: data_get($payload, 'payload.order.entity.id'),
            'amount' => data_get($payload, 'payload.payment.entity.amount'),
            'status' => data_get($payload, 'payload.payment.entity.status'),
        ];
    }
}
