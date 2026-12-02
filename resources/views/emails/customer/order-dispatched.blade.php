@extends('emails.layouts.order')

@section('email_title', __('Order Dispatched - Order #:number', ['number' => $order->order_number]))
@section('email_header_subtitle', __('Order Dispatched'))

@section('email_content')
    @php
        $awb = $order->awb();
        $courier = $order->courier_name ?: 'Delhivery';
        $courierTrackUrl = $order->publicCourierTrackUrl();
        $dispatchedAt = ($order->shipped_at ?: now())->timezone(config('app.timezone'))->format('d M Y, h:i A');
        $expectedDelivery = $order->delhivery_expected_delivery ?: $order->delivery_date;
    @endphp

    <p style="margin:0 0 8px;font-size:18px;font-weight:700;color:#0f172a;">
        {{ __('Hello :name,', ['name' => $order->customerDisplayName()]) }}
    </p>
    <p style="margin:0 0 22px;font-size:14px;line-height:1.65;color:#475569;">
        {{ __('Great news! Your Devbhoomi Naturals order has been packed and dispatched. You can track your shipment using the tracking details below.') }}
    </p>

    {{-- Highlighted Dispatch & Tracking Card --}}
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:12px;margin-bottom:24px;">
        <tr>
            <td style="padding:18px 20px;">
                <div style="font-size:15px;font-weight:700;color:#065f46;margin-bottom:12px;">
                    &#128666; {{ __('Shipment & Tracking Information') }}
                </div>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td style="padding:5px 0;font-size:13px;color:#047857;width:42%;">{{ __('Order Number') }}</td>
                        <td style="padding:5px 0;font-size:14px;color:#0f172a;font-weight:700;">#{{ $order->order_number }}</td>
                    </tr>
                    <tr>
                        <td style="padding:5px 0;font-size:13px;color:#047857;">{{ __('Courier Partner') }}</td>
                        <td style="padding:5px 0;font-size:14px;color:#0f172a;font-weight:600;">{{ $courier }}</td>
                    </tr>
                    @if($awb)
                    <tr>
                        <td style="padding:8px 0;font-size:13px;color:#047857;vertical-align:middle;">{{ __('Tracking ID / AWB') }}</td>
                        <td style="padding:8px 0;">
                            <span style="display:inline-block;padding:6px 12px;background:#ffffff;border:1px dashed #0d9488;border-radius:8px;font-family:Consolas,Monaco,monospace;font-size:15px;font-weight:700;color:#0f172a;letter-spacing:0.6px;">
                                {{ $awb }}
                            </span>
                        </td>
                    </tr>
                    @endif
                    <tr>
                        <td style="padding:5px 0;font-size:13px;color:#047857;">{{ __('Dispatched On') }}</td>
                        <td style="padding:5px 0;font-size:14px;color:#0f172a;">{{ $dispatchedAt }}</td>
                    </tr>
                    @if($expectedDelivery)
                    <tr>
                        <td style="padding:5px 0;font-size:13px;color:#047857;">{{ __('Expected Delivery') }}</td>
                        <td style="padding:5px 0;font-size:14px;color:#0f172a;font-weight:600;">{{ \Illuminate\Support\Carbon::parse($expectedDelivery)->format('d M Y') }}</td>
                    </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    {{-- CTA Buttons --}}
    <div style="text-align:center;margin:24px 0 28px;">
        @if($courierTrackUrl)
            <a href="{{ $courierTrackUrl }}" style="display:inline-block;padding:12px 26px;background:#0d9488;color:#ffffff;text-decoration:none;border-radius:9999px;font-weight:700;font-size:14px;margin:4px 6px;">
                {{ __('Track Shipment Live') }}
            </a>
        @endif
        <a href="{{ route('orders.track') }}" style="display:inline-block;padding:12px 24px;background:{{ $courierTrackUrl ? '#f1f5f9' : '#0d9488' }};color:{{ $courierTrackUrl ? '#0f172a' : '#ffffff' }};text-decoration:none;border-radius:9999px;font-weight:700;font-size:14px;border:1px solid {{ $courierTrackUrl ? '#cbd5e1' : '#0d9488' }};margin:4px 6px;">
            {{ __('Track on Website') }}
        </a>
    </div>

    {{-- Items & Shipping Summary --}}
    @if($order->items->isNotEmpty())
        <div style="margin-bottom:20px;">
            <div style="font-size:14px;font-weight:700;color:#0f172a;margin-bottom:10px;border-bottom:1px solid #e2e8f0;padding-bottom:6px;">
                {{ __('Items in Your Shipment') }}
            </div>
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                @foreach($order->items as $item)
                    <tr>
                        <td style="padding:6px 0;font-size:13px;color:#334155;">
                            {{ $item->product_name }}
                            @if(!empty($item->variant_label))
                                <span style="color:#64748b;">({{ $item->variant_label }})</span>
                            @endif
                            &times; {{ $item->qty }}
                        </td>
                        <td style="padding:6px 0;font-size:13px;color:#0f172a;font-weight:600;text-align:right;white-space:nowrap;">
                            ₹{{ number_format((float) $item->line_total, 2) }}
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;margin-bottom:20px;">
        <tr>
            <td style="padding:14px 16px;">
                <div style="font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px;">
                    {{ __('Delivery Address') }}
                </div>
                <div style="font-size:13px;line-height:1.55;color:#334155;">
                    @foreach($order->shippingAddressLines() as $line)
                        <div>{{ $line }}</div>
                    @endforeach
                </div>
            </td>
        </tr>
    </table>

    <p style="margin:20px 0 0;font-size:13px;line-height:1.65;color:#64748b;text-align:center;">
        {{ __('Thank you for shopping with Devbhoomi Naturals! If you have any questions about your shipment, simply reply to this email.') }}
    </p>
@endsection
