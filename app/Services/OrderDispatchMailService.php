<?php

namespace App\Services;

use App\Mail\OrderDispatchedMail;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class OrderDispatchMailService
{
    /**
     * Send "Order Dispatched" notification email with tracking ID to the customer.
     *
     * @param  bool  $force  When true, sends even if a dispatch email was already sent earlier.
     */
    public function sendIfDispatched(Order $order, bool $force = false): bool
    {
        $order->loadMissing(['items', 'shippingAddress', 'address', 'user', 'latestShipment']);

        if (! $force && $order->dispatched_mail_sent_at) {
            return false;
        }

        $recipient = $order->customerDisplayEmail();
        if (! $recipient) {
            Log::info('Order dispatch email skipped: customer email missing.', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
            ]);

            return false;
        }

        try {
            Mail::to($recipient)->send(new OrderDispatchedMail($order));

            $order->forceFill([
                'dispatched_mail_sent_at' => now(),
            ])->saveQuietly();

            $awb = $order->awb();
            DB::table('order_activity_logs')->insert([
                'order_id' => $order->id,
                'user_id' => auth()->id(),
                'activity' => 'Dispatch email sent',
                'description' => 'Order dispatched email sent to '.$recipient
                    .($awb ? ' (Courier: '.($order->courier_name ?: 'Delhivery').', Tracking ID: '.$awb.').' : '.'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to send order dispatched email.', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'recipient' => $recipient,
                'error' => $e->getMessage(),
            ]);
            report($e);

            return false;
        }
    }
}
