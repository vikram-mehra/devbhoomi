<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\PaymentLink;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OrderPaymentLinkMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public Order $order;

    public PaymentLink $paymentLink;

    public string $paymentUrl;

    public function __construct(Order $order, PaymentLink $paymentLink)
    {
        $this->order = $order;
        $this->paymentLink = $paymentLink;
        $this->paymentUrl = $paymentLink->effectiveUrl();
    }

    public function build()
    {
        return $this->subject(__('Complete Payment for Order #:number (₹:amount)', [
            'number' => $this->order->order_number,
            'amount' => number_format($this->order->payableAmount(), 2),
        ]))->view('emails.customer.payment-link');
    }
}
