@extends('layouts.market')

@section('title', __('Pay Order #:num', ['num' => $order->order_number]))

@section('content')
<div class="container py-4 py-md-5" style="max-width: 720px;">
    @if(session('status'))
        <div class="alert alert-success border-0 shadow-sm mb-4">{{ session('status') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 shadow-sm mb-4">{{ session('error') }}</div>
    @endif

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-header text-white py-3 px-4" style="background: linear-gradient(135deg, #2d5a3d, #0d9488);">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <div class="small opacity-75">{{ config('app.name') }}</div>
                    <h1 class="h5 fw-bold mb-0">{{ __('Order #:num', ['num' => $order->order_number]) }}</h1>
                </div>
                <span class="badge rounded-pill px-3 py-2 {{ $isPaid ? 'bg-white text-success' : ($isExpired || $isCancelled ? 'bg-danger text-white' : 'bg-warning text-dark') }}">
                    {{ $isPaid ? __('Paid') : ($isExpired ? __('Link Expired') : ($isCancelled ? __('Cancelled') : __('Payment Pending'))) }}
                </span>
            </div>
        </div>

        <div class="card-body p-4">
            @if($isPaid)
                <div class="text-center py-3">
                    <div class="mb-3 text-success" style="font-size: 3rem;"><i class="bi bi-check-circle-fill"></i></div>
                    <h2 class="h4 fw-bold text-dark mb-2">{{ __('Payment Completed!') }}</h2>
                    <p class="text-muted mb-3">
                        {{ __('Thank you, :name! Your payment of ₹:amount for Order #:num has been received and your order is confirmed.', [
                            'name' => $order->customerDisplayName(),
                            'amount' => number_format((float) $order->total, 2),
                            'num' => $order->order_number,
                        ]) }}
                    </p>
                    @if($order->razorpay_payment_id || $order->payment_ref)
                        <div class="small text-muted mb-4">
                            {{ __('Payment Reference:') }} <code>{{ $order->razorpay_payment_id ?: $order->payment_ref }}</code>
                        </div>
                    @endif
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="{{ route('orders.track') }}" class="btn btn-primary rounded-pill px-4">{{ __('Track Order') }}</a>
                        <a href="{{ route('market.home') }}" class="btn btn-outline-secondary rounded-pill px-4">{{ __('Continue Shopping') }}</a>
                    </div>
                </div>
            @elseif($isExpired || $isCancelled)
                <div class="text-center py-3">
                    <div class="mb-3 text-danger" style="font-size: 3rem;"><i class="bi bi-x-circle-fill"></i></div>
                    <h2 class="h4 fw-bold text-dark mb-2">{{ $isExpired ? __('Payment Link Expired') : __('Order Cancelled') }}</h2>
                    <p class="text-muted mb-4">
                        {{ __('This payment link is no longer active. Please contact our support team to request a fresh payment link or place a new order.') }}
                    </p>
                    <a href="{{ route('pages.contact') }}" class="btn btn-outline-primary rounded-pill px-4">{{ __('Contact Support') }}</a>
                </div>
            @else
                {{-- Order Details Summary --}}
                <div class="mb-4">
                    <div class="row g-3 small">
                        <div class="col-md-6">
                            <div class="text-muted mb-1">{{ __('Customer') }}</div>
                            <div class="fw-semibold text-dark">{{ $order->customerDisplayName() }}</div>
                            @if($order->customerDisplayEmail())
                                <div class="text-muted">{{ $order->customerDisplayEmail() }}</div>
                            @endif
                            <div class="text-muted">{{ $order->customerDisplayPhone() }}</div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted mb-1">{{ __('Delivery Address') }}</div>
                            @foreach($order->shippingAddressLines() as $line)
                                <div class="text-dark">{{ $line }}</div>
                            @endforeach
                        </div>
                    </div>
                </div>

                @if($order->items->isNotEmpty())
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>{{ __('Item') }}</th>
                                    <th class="text-center">{{ __('Qty') }}</th>
                                    <th class="text-end">{{ __('Total') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($order->items as $item)
                                    <tr>
                                        <td>{{ $item->product_name }}</td>
                                        <td class="text-center">{{ $item->qty }}</td>
                                        <td class="text-end">₹{{ number_format((float) $item->line_total, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="bg-light rounded-3 p-3 mb-4 small">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">{{ __('Subtotal') }}</span>
                        <span>₹{{ number_format((float) $order->subtotal, 2) }}</span>
                    </div>
                    @if((float) $order->shipping > 0)
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">{{ __('Shipping') }}</span>
                            <span>₹{{ number_format((float) $order->shipping, 2) }}</span>
                        </div>
                    @endif
                    @if((float) $order->discount > 0)
                        <div class="d-flex justify-content-between mb-1 text-success">
                            <span>{{ __('Discount') }}</span>
                            <span>-₹{{ number_format((float) $order->discount, 2) }}</span>
                        </div>
                    @endif
                    @if((float) $order->wallet_used > 0)
                        <div class="d-flex justify-content-between mb-1 text-success">
                            <span>{{ __('Wallet Applied') }}</span>
                            <span>-₹{{ number_format((float) $order->wallet_used, 2) }}</span>
                        </div>
                    @endif
                    <hr class="my-2">
                    <div class="d-flex justify-content-between fs-5 fw-bold text-dark">
                        <span>{{ __('Amount Payable') }}</span>
                        <span class="text-success">₹{{ number_format($payable, 2) }}</span>
                    </div>
                </div>

                <div id="plError" class="alert alert-danger small d-none mb-3"></div>

                @if($razorpayLive)
                    <button type="button" id="plPayBtn" class="btn btn-primary btn-lg w-100 rounded-pill fw-bold shadow-sm" style="background: #2d5a3d; border-color: #2d5a3d;">
                        <i class="bi bi-lock-fill me-2"></i>{{ __('Pay ₹:amount Securely', ['amount' => number_format($payable, 2)]) }}
                    </button>
                    <p class="text-center text-muted small mt-2 mb-0">
                        <i class="bi bi-shield-check text-success me-1"></i>{{ __('Secured by Razorpay · UPI, Cards, Netbanking & Wallets accepted') }}
                    </p>
                @else
                    <form method="post" action="{{ route('pay.link.dummy', $token) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-lg w-100 rounded-pill fw-bold shadow-sm" style="background: #2d5a3d; border-color: #2d5a3d;">
                            {{ __('Pay ₹:amount Now (Demo)', ['amount' => number_format($payable, 2)]) }}
                        </button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</div>
@endsection

@if(! $isPaid && ! $isExpired && ! $isCancelled && $razorpayLive)
@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(function () {
    var btn = document.getElementById('plPayBtn');
    var errEl = document.getElementById('plError');
    var busy = false;

    function showError(msg) {
        if (!errEl) return;
        errEl.textContent = msg;
        errEl.classList.remove('d-none');
    }

    if (btn) {
        btn.addEventListener('click', function () {
            if (busy) return;
            busy = true;
            if (errEl) errEl.classList.add('d-none');
            var origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>{{ __("Opening payment gateway…") }}';

            fetch(@json(route('pay.link.order', $token)), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': @json(csrf_token()),
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                credentials: 'same-origin',
            }).then(function (r) {
                return r.json().then(function (data) { return { ok: r.ok, data: data }; });
            }).then(function (res) {
                if (!res.ok || (res.data && res.data.error)) {
                    busy = false;
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                    showError(res.data && res.data.message ? res.data.message : @json(__('Could not initiate payment. Please try again.')));
                    return;
                }

                var options = {
                    key: @json($key),
                    amount: res.data.amount,
                    currency: 'INR',
                    name: @json(config('app.name')),
                    description: @json('Order #' . $order->order_number),
                    order_id: res.data.id,
                    prefill: {
                        name: @json($prefill['name'] ?? ''),
                        email: @json($prefill['email'] ?? ''),
                        contact: @json($prefill['contact'] ?? ''),
                    },
                    theme: { color: '#2d5a3d' },
                    handler: function (response) {
                        var f = document.createElement('form');
                        f.method = 'POST';
                        f.action = @json(route('pay.link.verify', $token));
                        f.innerHTML = '<input type="hidden" name="_token" value="' + @json(csrf_token()) + '">' +
                            '<input type="hidden" name="razorpay_order_id" value="' + response.razorpay_order_id + '">' +
                            '<input type="hidden" name="razorpay_payment_id" value="' + response.razorpay_payment_id + '">' +
                            '<input type="hidden" name="razorpay_signature" value="' + response.razorpay_signature + '">';
                        document.body.appendChild(f);
                        f.submit();
                    },
                    modal: {
                        ondismiss: function () {
                            busy = false;
                            btn.disabled = false;
                            btn.innerHTML = origHtml;
                        },
                    },
                };

                var rzp = new Razorpay(options);
                rzp.on('payment.failed', function (resp) {
                    busy = false;
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                    showError((resp.error && resp.error.description) || @json(__('Payment failed. Please try again.')));
                });
                rzp.open();
            }).catch(function () {
                busy = false;
                btn.disabled = false;
                btn.innerHTML = origHtml;
                showError(@json(__('Network error. Please check your internet connection and try again.')));
            });
        });
    }
})();
</script>
@endpush
@endif
