@extends('emails.layouts.order')

@section('email_title', __('Complete Your Payment - Order #:number', ['number' => $order->order_number]))
@section('email_header_subtitle', __('Payment Link'))

@section('email_content')
    @php
        $payable = $order->payableAmount();
    @endphp

    <p style="margin:0 0 8px;font-size:18px;font-weight:700;color:#0f172a;">
        {{ __('Hello :name,', ['name' => $order->customerDisplayName()]) }}
    </p>
    <p style="margin:0 0 22px;font-size:14px;line-height:1.65;color:#475569;">
        {{ __('Please complete the payment for your Devbhoomi Naturals order using the secure payment link below. Once payment is completed, we will immediately confirm and process your order.') }}
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;margin-bottom:24px;">
        <tr>
            <td style="padding:18px 20px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td style="padding:5px 0;font-size:13px;color:#64748b;width:45%;">{{ __('Order Number') }}</td>
                        <td style="padding:5px 0;font-size:14px;color:#0f172a;font-weight:700;">#{{ $order->order_number }}</td>
                    </tr>
                    <tr>
                        <td style="padding:5px 0;font-size:13px;color:#64748b;">{{ __('Amount Payable') }}</td>
                        <td style="padding:5px 0;font-size:17px;color:#0d9488;font-weight:800;">₹{{ number_format($payable, 2) }}</td>
                    </tr>
                    @if(!empty($paymentLink?->expires_at))
                    <tr>
                        <td style="padding:5px 0;font-size:13px;color:#64748b;">{{ __('Valid Until') }}</td>
                        <td style="padding:5px 0;font-size:13px;color:#0f172a;">{{ $paymentLink->expires_at->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</td>
                    </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <div style="text-align:center;margin:24px 0 24px;">
        <a href="{{ $paymentUrl }}" style="display:inline-block;padding:14px 32px;background:#0d9488;color:#ffffff;text-decoration:none;border-radius:9999px;font-weight:700;font-size:15px;">
            {{ __('Pay ₹:amount Now', ['amount' => number_format($payable, 2)]) }}
        </a>
    </div>

    @if($order->items->isNotEmpty())
        <div style="margin-bottom:20px;">
            <div style="font-size:14px;font-weight:700;color:#0f172a;margin-bottom:8px;border-bottom:1px solid #e2e8f0;padding-bottom:6px;">
                {{ __('Order Summary') }}
            </div>
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                @foreach($order->items as $item)
                    <tr>
                        <td style="padding:5px 0;font-size:13px;color:#334155;">{{ $item->product_name }} &times; {{ $item->qty }}</td>
                        <td style="padding:5px 0;font-size:13px;color:#0f172a;font-weight:600;text-align:right;">₹{{ number_format((float) $item->line_total, 2) }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    <p style="margin:16px 0 0;font-size:12px;line-height:1.6;color:#64748b;word-break:break-all;">
        {{ __('If the button does not work, copy and open this link in your browser:') }}<br>
        <a href="{{ $paymentUrl }}" style="color:#0d9488;">{{ $paymentUrl }}</a>
    </p>
@endsection
