<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OrderDispatchedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public Order $order;

    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    public function build()
    {
        $awb = $this->order->awb();
        $subject = $awb
            ? __('Your Order #:number has been Dispatched (Tracking ID: :awb)', [
                'number' => $this->order->order_number,
                'awb' => $awb,
            ])
            : __('Your Order #:number has been Dispatched!', [
                'number' => $this->order->order_number,
            ]);

        return $this->subject($subject)
            ->view('emails.customer.order-dispatched');
    }
}
