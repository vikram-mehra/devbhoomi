@extends('layouts.admin')

@section('title', __('Prepayment Order #:num', ['num' => $order->order_number]))
@section('page_subtitle', __('Update unpaid order items, address, totals, and generate or send a direct payment link.'))

@section('breadcrumbs')
    <nav class="admin-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ auth()->user()->adminHomeUrl() }}">{{ __('Home') }}</a>
        <span class="admin-breadcrumb__sep" aria-hidden="true">/</span>
        <a href="{{ route('admin.prepayment-orders.index') }}">{{ __('Prepayment Orders') }}</a>
        <span class="admin-breadcrumb__sep" aria-hidden="true">/</span>
        <span>#{{ $order->order_number }}</span>
    </nav>
@endsection

@section('content')
    @php
        $activeLink = $order->activePaymentLink();
        $payLink = $activeLink?->effectiveUrl();
        $payable = $order->payableAmount();
        $addr = $order->shippingAddress ?: $order->address;
        $phoneDigits = preg_replace('/\D+/', '', $order->customerDisplayPhone());
        if (strlen($phoneDigits) === 10) {
            $phoneDigits = '91'.$phoneDigits;
        }
        $waMessage = $payLink
            ? rawurlencode("Hello {$order->customerDisplayName()}, please complete your payment of ₹".number_format($payable, 0)." for Devbhoomi Naturals Order #{$order->order_number} using this secure link: {$payLink}")
            : '';
    @endphp

    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm mb-4">
            <ul class="mb-0 small">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Payment Link Action Card --}}
    <div class="card border-0 shadow-sm mb-4" style="border-left: 4px solid #0d9488 !important;">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                <div>
                    <h6 class="fw-bold mb-1 d-flex align-items-center gap-2">
                        <i class="bi bi-credit-card-2-front text-primary"></i>
                        {{ __('Customer Payment Link') }}
                        <span class="badge bg-{{ $order->payment_status === 'paid' ? 'success' : ($order->payment_status === 'failed' ? 'danger' : 'warning text-dark') }}">
                            {{ ucfirst((string) $order->payment_status) }}
                        </span>
                    </h6>
                    <p class="small text-muted mb-0">
                        {{ __('Payable Amount:') }} <strong class="text-dark">₹{{ number_format($payable, 0) }}</strong>
                        @if($activeLink?->expires_at)
                            · {{ __('Valid until:') }} <strong>{{ $activeLink->expires_at->tz('Asia/Kolkata')->format('d M Y, h:i A') }}</strong>
                        @endif
                        @if($activeLink?->sent_at)
                            · <span class="text-success">{{ __('Emailed on:') }} {{ $activeLink->sent_at->tz('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                        @endif
                    </p>
                </div>

                @if($order->payment_status !== 'paid')
                    <form method="post" action="{{ route('admin.prepayment-orders.generate-link', $order) }}" class="d-inline-flex align-items-center gap-2">
                        @csrf
                        <select name="expiry_days" class="form-select form-select-sm" style="width: auto;" title="{{ __('Link validity') }}">
                            <option value="3">{{ __('Valid 3 days') }}</option>
                            <option value="7" selected>{{ __('Valid 7 days') }}</option>
                            <option value="15">{{ __('Valid 15 days') }}</option>
                            <option value="30">{{ __('Valid 30 days') }}</option>
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold">
                            <i class="bi bi-link-45deg me-1"></i>{{ $payLink ? __('Regenerate Link') : __('Generate Payment Link') }}
                        </button>
                    </form>
                @endif
            </div>

            @if($payLink)
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-lg-7">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light"><i class="bi bi-link"></i></span>
                            <input type="text" class="form-control font-monospace bg-light" id="paymentLinkInput" value="{{ $payLink }}" readonly>
                            <button type="button" class="btn btn-outline-primary js-copy-link" data-link="{{ $payLink }}">
                                <i class="bi bi-clipboard me-1"></i>{{ __('Copy') }}
                            </button>
                            <a href="{{ $payLink }}" target="_blank" rel="noopener" class="btn btn-outline-secondary" title="{{ __('Preview payment page') }}">
                                <i class="bi bi-box-arrow-up-right"></i>
                            </a>
                        </div>
                    </div>
                    <div class="col-12 col-lg-5 d-flex flex-wrap gap-2 justify-content-lg-end">
                        @if($phoneDigits)
                            <a href="https://wa.me/{{ $phoneDigits }}?text={{ $waMessage }}" target="_blank" rel="noopener" class="btn btn-sm btn-success">
                                <i class="bi bi-whatsapp me-1"></i>{{ __('Share on WhatsApp') }}
                            </a>
                        @endif
                        @if($order->customerDisplayEmail())
                            <form method="post" action="{{ route('admin.prepayment-orders.send-link', $order) }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-info text-white">
                                    <i class="bi bi-envelope-fill me-1"></i>{{ $activeLink?->sent_at ? __('Resend Link Email') : __('Email Link to Customer') }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @elseif($order->payment_status !== 'paid')
                <div class="small text-muted bg-light rounded p-2 px-3">
                    <i class="bi bi-info-circle me-1"></i>
                    {{ __('Click "Generate Payment Link" to create a secure, login-free payment URL you can copy, email, or share via WhatsApp. If this order was cancelled/failed, generating a link automatically reopens it for payment.') }}
                </div>
            @endif
        </div>
    </div>

    {{-- Main Edit Order Form --}}
    <form method="post" action="{{ route('admin.prepayment-orders.update', $order) }}" id="prepaymentEditForm">
        @csrf
        @method('PATCH')

        <div class="row g-4 mb-4">
            {{-- Customer & Payment Status --}}
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header"><strong>{{ __('Customer & Payment Settings') }}</strong></div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">{{ __('Customer Name') }} <span class="text-danger">*</span></label>
                                <input type="text" name="customer_name" class="form-control form-control-sm" required value="{{ old('customer_name', $order->customerDisplayName()) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">{{ __('Email') }}</label>
                                <input type="email" name="customer_email" class="form-control form-control-sm" value="{{ old('customer_email', $order->customerDisplayEmail()) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">{{ __('Phone') }}</label>
                                <input type="text" name="customer_phone" class="form-control form-control-sm" value="{{ old('customer_phone', $order->customer_phone ?: ($addr->phone ?? '')) }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">{{ __('Order Status') }}</label>
                                <select name="status" class="form-select form-select-sm">
                                    @foreach(\App\Models\Order::adminStatusOptions() as $k => $v)
                                        <option value="{{ $k }}" @selected(old('status', $order->status) === $k)>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">{{ __('Payment Method') }}</label>
                                <select name="payment_method" class="form-select form-select-sm">
                                    <option value="razorpay" @selected(old('payment_method', $order->payment_method) === 'razorpay')>Razorpay (Prepaid)</option>
                                    <option value="cod" @selected(old('payment_method', $order->payment_method) === 'cod')>COD</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">{{ __('Payment Status') }}</label>
                                <select name="payment_status" class="form-select form-select-sm">
                                    @foreach(\App\Models\Order::paymentStatusOptions() as $k => $v)
                                        <option value="{{ $k }}" @selected(old('payment_status', $order->payment_status) === $k)>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">{{ __('Payment Reference / Transaction ID (optional)') }}</label>
                                <input type="text" name="payment_ref" class="form-control form-control-sm" value="{{ old('payment_ref', $order->payment_ref ?: $order->razorpay_payment_id) }}" placeholder="{{ __('e.g. UPI Ref / Razorpay Payment ID if paid manually') }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">{{ __('Admin / Order Notes') }}</label>
                                <textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="{{ __('Internal notes or customer instructions…') }}">{{ old('notes', $order->notes) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Shipping Address --}}
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header"><strong>{{ __('Shipping Address') }}</strong></div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">{{ __('Recipient Name') }}</label>
                                <input type="text" name="address_name" class="form-control form-control-sm" value="{{ old('address_name', $addr->name ?? $order->customerDisplayName()) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">{{ __('Delivery Phone') }}</label>
                                <input type="text" name="address_phone" class="form-control form-control-sm" value="{{ old('address_phone', $addr->phone ?? $order->customer_phone) }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">{{ __('Address Line 1') }}</label>
                                <input type="text" name="address_line1" class="form-control form-control-sm" value="{{ old('address_line1', $addr->line1 ?? '') }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">{{ __('Address Line 2') }}</label>
                                <input type="text" name="address_line2" class="form-control form-control-sm" value="{{ old('address_line2', $addr->line2 ?? '') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">{{ __('City') }}</label>
                                <input type="text" name="address_city" class="form-control form-control-sm" value="{{ old('address_city', $addr->city ?? '') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">{{ __('State') }}</label>
                                <input type="text" name="address_state" class="form-control form-control-sm" value="{{ old('address_state', $addr->state ?? '') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">{{ __('Pincode') }}</label>
                                <input type="text" name="address_pincode" class="form-control form-control-sm" value="{{ old('address_pincode', $addr->pincode ?? '') }}">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Editable Order Items & Totals --}}
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>{{ __('Order Items & Pricing') }}</strong>
                <span class="small text-muted">{{ __('Set Qty to 0 to remove an item (when multiple items exist).') }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('Product') }}</th>
                            <th style="width: 110px;">{{ __('Qty') }}</th>
                            <th style="width: 150px;">{{ __('Unit Price (₹)') }}</th>
                            <th class="text-end" style="width: 140px;">{{ __('Line Total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order->items as $item)
                            <tr class="js-item-row">
                                <td>
                                    <div class="fw-semibold">{{ $item->product_name }}</div>
                                    <div class="small text-muted">
                                        {{ $item->sku ?: optional($item->variant)->sku ?: '' }}
                                        @if($item->variant) · {{ $item->variant->label() }} @endif
                                    </div>
                                </td>
                                <td>
                                    <input type="number" name="items[{{ $item->id }}][qty]" value="{{ old('items.'.$item->id.'.qty', $item->qty) }}" min="{{ $order->items->count() > 1 ? 0 : 1 }}" max="99" class="form-control form-control-sm js-item-qty">
                                </td>
                                <td>
                                    <input type="number" step="1" min="0" name="items[{{ $item->id }}][unit_price]" value="{{ old('items.'.$item->id.'.unit_price', (int) round((float) $item->unit_price)) }}" class="form-control form-control-sm js-item-price">
                                </td>
                                <td class="text-end fw-semibold js-item-total">
                                    ₹{{ number_format((float) $item->line_total, 0) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body border-top bg-light bg-opacity-50">
                <div class="row g-3 justify-content-end align-items-end">
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label small fw-semibold mb-1">{{ __('Shipping Charge (₹)') }}</label>
                        <input type="number" step="1" min="0" name="shipping" id="inputShipping" value="{{ old('shipping', (int) round((float) $order->shipping)) }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label small fw-semibold mb-1">{{ __('Discount (₹)') }}</label>
                        <input type="number" step="1" min="0" name="discount" id="inputDiscount" value="{{ old('discount', (int) round((float) $order->discount)) }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-12 col-md-6 col-lg-4 text-md-end">
                        <div class="small text-muted">{{ __('Calculated Subtotal:') }} <strong id="calcSubtotal">₹{{ number_format((float) $order->subtotal, 0) }}</strong></div>
                        <div class="fs-5 fw-bold text-primary">{{ __('Grand Total:') }} <span id="calcTotal">₹{{ number_format((float) $order->total, 0) }}</span></div>
                    </div>
                </div>
            </div>
            <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <a href="{{ route('admin.prepayment-orders.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>{{ __('Back to Prepayment Orders') }}
                </a>
                <button type="submit" class="btn btn-primary px-4 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i>{{ __('Save Order Changes') }}
                </button>
            </div>
        </div>
    </form>

    {{-- Payment Link History (from payment_links table) --}}
    @if($order->paymentLinks->isNotEmpty())
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header"><strong>{{ __('Payment Link History') }}</strong></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 admin-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Amount') }}</th>
                            <th>{{ __('Created By') }}</th>
                            <th>{{ __('Created') }}</th>
                            <th>{{ __('Expires') }}</th>
                            <th>{{ __('Emailed') }}</th>
                            <th>{{ __('Paid At / Ref') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order->paymentLinks as $pl)
                            @php
                                $badge = match ($pl->status) {
                                    'paid' => 'success',
                                    'active' => $pl->isExpired() ? 'secondary' : 'primary',
                                    'cancelled' => 'secondary',
                                    default => 'warning',
                                };
                                $label = ($pl->status === 'active' && $pl->isExpired()) ? 'Expired' : ucfirst($pl->status);
                            @endphp
                            <tr>
                                <td class="small text-muted">#{{ $pl->id }}</td>
                                <td><span class="badge bg-{{ $badge }}">{{ $label }}</span></td>
                                <td class="fw-semibold">₹{{ number_format((float) $pl->amount, 0) }}</td>
                                <td class="small">{{ $pl->creator->name ?? 'System' }}</td>
                                <td class="small text-muted">{{ $pl->created_at?->tz('Asia/Kolkata')?->format('d M Y, h:i A') ?: '—' }}</td>
                                <td class="small text-muted">{{ $pl->expires_at?->tz('Asia/Kolkata')?->format('d M Y, h:i A') ?: '—' }}</td>
                                <td class="small text-muted">{{ $pl->sent_at?->tz('Asia/Kolkata')?->format('d M Y, h:i A') ?: '—' }}</td>
                                <td class="small">
                                    @if($pl->paid_at)
                                        {{ $pl->paid_at->tz('Asia/Kolkata')->format('d M Y, h:i A') }}
                                        @if($pl->payment_ref) <code class="ms-1">{{ $pl->payment_ref }}</code> @endif
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @push('scripts')
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        function formatRupee(n) {
            return '₹' + Math.round(n).toLocaleString('en-IN');
        }
        function recalc() {
            var subtotal = 0;
            document.querySelectorAll('.js-item-row').forEach(function (row) {
                var qty = parseFloat(row.querySelector('.js-item-qty')?.value || 0) || 0;
                var price = parseFloat(row.querySelector('.js-item-price')?.value || 0) || 0;
                var line = Math.max(0, qty * price);
                subtotal += line;
                var totalCell = row.querySelector('.js-item-total');
                if (totalCell) totalCell.textContent = formatRupee(line);
            });
            var shipping = parseFloat(document.getElementById('inputShipping')?.value || 0) || 0;
            var discount = parseFloat(document.getElementById('inputDiscount')?.value || 0) || 0;
            var grand = Math.max(0, subtotal + shipping - discount);
            var subEl = document.getElementById('calcSubtotal');
            var totEl = document.getElementById('calcTotal');
            if (subEl) subEl.textContent = formatRupee(subtotal);
            if (totEl) totEl.textContent = formatRupee(grand);
        }

        document.querySelectorAll('.js-item-qty, .js-item-price, #inputShipping, #inputDiscount').forEach(function (el) {
            el.addEventListener('input', recalc);
        });

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.js-copy-link');
            if (!btn) return;
            var link = btn.getAttribute('data-link') || '';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(link).then(function () {
                    var orig = btn.innerHTML;
                    btn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Copied!';
                    setTimeout(function () { btn.innerHTML = orig; }, 1600);
                });
            }
        });
    });
    </script>
    @endpush
@endsection
