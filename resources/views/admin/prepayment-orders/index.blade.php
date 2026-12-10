@extends('layouts.admin')

@section('title', __('Prepayment Orders'))
@section('page_subtitle', __('Manage unpaid & failed orders, update order details, and generate direct payment links for customers.'))

@php
    $statusClasses = [
        'pending' => 'warning',
        'placed' => 'info',
        'confirmed' => 'primary',
        'processing' => 'primary',
        'packed' => 'info',
        'cancelled' => 'danger',
        'shipped' => 'secondary',
        'delivered' => 'success',
        'returned' => 'dark',
    ];
@endphp

@section('content')
    @if(session('generated_payment_link'))
        @php $gen = session('generated_payment_link'); @endphp
        <div class="alert alert-success border-0 shadow-sm mb-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <div class="fw-bold mb-1">
                        <i class="bi bi-link-45deg me-1"></i>{{ __('Payment Link Ready for Order #:num', ['num' => $gen['order_number']]) }}
                    </div>
                    <div class="small font-monospace text-break">{{ $gen['url'] }}</div>
                </div>
                <button type="button" class="btn btn-sm btn-success rounded-pill px-3 js-copy-link" data-link="{{ $gen['url'] }}">
                    <i class="bi bi-clipboard me-1"></i>{{ __('Copy Link') }}
                </button>
            </div>
        </div>
    @endif

    {{-- Stats Row --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg">
            <div class="admin-stat-card h-100">
                <div class="admin-stat-card__label">{{ __('Total Unpaid Orders') }}</div>
                <div class="admin-stat-card__value">{{ number_format($stats['total_unpaid']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="admin-stat-card h-100">
                <div class="admin-stat-card__label">{{ __('Pending Payment') }}</div>
                <div class="admin-stat-card__value text-warning">{{ number_format($stats['pending_unpaid']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="admin-stat-card h-100">
                <div class="admin-stat-card__label">{{ __('Failed Payment') }}</div>
                <div class="admin-stat-card__value text-danger">{{ number_format($stats['failed_payment']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="admin-stat-card h-100">
                <div class="admin-stat-card__label">{{ __('Unpaid Value') }}</div>
                <div class="admin-stat-card__value">₹{{ number_format($stats['total_amount'], 0) }}</div>
            </div>
        </div>
        <div class="col-12 col-lg">
            <div class="admin-stat-card h-100">
                <div class="admin-stat-card__label">{{ __('Active Payment Links') }}</div>
                <div class="admin-stat-card__value text-primary">{{ number_format($stats['active_links']) }}</div>
            </div>
        </div>
    </div>

    {{-- Filter Card --}}
    <div class="card border-0 shadow-sm admin-data-card mb-3">
        <div class="card-body">
            <form method="get" action="{{ route('admin.prepayment-orders.index') }}" class="row g-2 align-items-end">
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('Order Number') }}</label>
                    <input type="text" class="form-control form-control-sm" name="order_id" value="{{ request('order_id') }}" placeholder="{{ __('e.g. 100025') }}">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('Customer / Phone / Email') }}</label>
                    <input type="text" class="form-control form-control-sm" name="customer" value="{{ request('customer') }}" placeholder="{{ __('Search…') }}">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('Payment Status') }}</label>
                    <select class="form-select form-select-sm" name="payment_status">
                        <option value="">{{ __('All Unpaid') }}</option>
                        <option value="unpaid" @selected(request('payment_status') === 'unpaid')>{{ __('Unpaid') }}</option>
                        <option value="failed" @selected(request('payment_status') === 'failed')>{{ __('Failed') }}</option>
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('Order Status') }}</label>
                    <select class="form-select form-select-sm" name="order_status">
                        <option value="">{{ __('All') }}</option>
                        @foreach(\App\Models\Order::adminStatusOptions() as $k => $v)
                            <option value="{{ $k }}" @selected(request('order_status') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('From') }}</label>
                    <input type="date" class="form-control form-control-sm" name="date_from" value="{{ request('date_from') }}">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('To') }}</label>
                    <input type="date" class="form-control form-control-sm" name="date_to" value="{{ request('date_to') }}">
                </div>
                <div class="col-12 d-flex flex-wrap gap-2 pt-1">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>{{ __('Apply Filters') }}</button>
                    <a href="{{ route('admin.prepayment-orders.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Reset') }}</a>
                </div>
            </form>
        </div>
    </div>

    {{-- Unpaid Orders Table --}}
    <div class="card border-0 shadow-sm admin-data-card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <span class="admin-data-card__title d-block">{{ __('Unpaid / Prepayment Orders') }}</span>
                <span class="admin-data-card__meta">{{ __('Edit order details, update totals, or generate & share a direct payment link.') }}</span>
            </div>
            <span class="badge rounded-pill px-3 py-2 fw-semibold border" style="background: var(--admin-teal-soft); color: var(--admin-teal-hover); border-color: rgba(13, 148, 136, 0.25) !important;">
                {{ $orders->total() }} {{ __('orders') }}
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('Order #') }}</th>
                            <th>{{ __('Customer') }}</th>
                            <th>{{ __('Amount') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th style="min-width: 240px;">{{ __('Payment Link') }}</th>
                            <th>{{ __('Date') }}</th>
                            <th class="text-end">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($orders as $order)
                            @php
                                $activeLink = $order->activePaymentLink();
                                $payLink = $activeLink?->effectiveUrl();
                                $payable = $order->payableAmount();
                                $phoneDigits = preg_replace('/\D+/', '', $order->customerDisplayPhone());
                                if (strlen($phoneDigits) === 10) {
                                    $phoneDigits = '91'.$phoneDigits;
                                }
                                $waMessage = $payLink
                                    ? rawurlencode("Hello {$order->customerDisplayName()}, please complete your payment of ₹".number_format($payable, 0)." for Devbhoomi Naturals Order #{$order->order_number} using this secure link: {$payLink}")
                                    : '';
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('admin.prepayment-orders.edit', $order) }}" class="fw-bold text-decoration-none">
                                        #{{ $order->order_number }}
                                    </a>
                                    <div class="small text-muted">{{ $order->items->count() }} {{ __('item(s)') }} · {{ strtoupper((string) $order->payment_method) }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold small">{{ $order->customerDisplayName() }}</div>
                                    <div class="small text-muted">{{ $order->customerDisplayPhone() }}</div>
                                    @if($order->customerDisplayEmail())
                                        <div class="small text-muted text-break" style="max-width: 190px;">{{ $order->customerDisplayEmail() }}</div>
                                    @endif
                                </td>
                                <td class="fw-bold text-nowrap">
                                    ₹{{ number_format($payable, 0) }}
                                    @if((float) $order->shipping > 0)
                                        <div class="small fw-normal text-muted">incl. ₹{{ number_format((float) $order->shipping, 0) }} ship</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    <span class="badge bg-{{ $order->payment_status === 'failed' ? 'danger' : 'warning text-dark' }} mb-1">
                                        {{ ucfirst((string) $order->payment_status) }}
                                    </span>
                                    <div>
                                        <span class="badge bg-{{ $statusClasses[$order->status] ?? 'secondary' }}-subtle text-{{ $statusClasses[$order->status] ?? 'secondary' }} border">
                                            {{ \App\Models\Order::statusLabel($order->status) }}
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    @if($payLink)
                                        <div class="input-group input-group-sm mb-1" style="max-width: 260px;">
                                            <input type="text" class="form-control form-control-sm font-monospace bg-light" value="{{ $payLink }}" readonly>
                                            <button type="button" class="btn btn-outline-primary js-copy-link" data-link="{{ $payLink }}" title="{{ __('Copy payment link') }}">
                                                <i class="bi bi-clipboard"></i>
                                            </button>
                                        </div>
                                        <div class="d-flex flex-wrap align-items-center gap-1">
                                            @if($phoneDigits)
                                                <a href="https://wa.me/{{ $phoneDigits }}?text={{ $waMessage }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success py-0 px-2" style="font-size: 0.72rem;" title="{{ __('Share on WhatsApp') }}">
                                                    <i class="bi bi-whatsapp me-1"></i>WhatsApp
                                                </a>
                                            @endif
                                            @if($order->customerDisplayEmail())
                                                <form method="post" action="{{ route('admin.prepayment-orders.send-link', $order) }}" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-info py-0 px-2" style="font-size: 0.72rem;" title="{{ __('Email payment link to customer') }}">
                                                        <i class="bi bi-envelope me-1"></i>{{ $activeLink?->sent_at ? __('Resend Mail') : __('Email Link') }}
                                                    </button>
                                                </form>
                                            @endif
                                            <form method="post" action="{{ route('admin.prepayment-orders.generate-link', $order) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size: 0.72rem;" title="{{ __('Generate fresh link') }}">
                                                    <i class="bi bi-arrow-clockwise"></i>
                                                </button>
                                            </form>
                                        </div>
                                        @if($activeLink?->expires_at)
                                            <div class="text-muted mt-1" style="font-size: 0.7rem;">
                                                {{ __('Expires') }}: {{ $activeLink->expires_at->tz('Asia/Kolkata')->format('d M, h:i A') }}
                                            </div>
                                        @endif
                                    @else
                                        <form method="post" action="{{ route('admin.prepayment-orders.generate-link', $order) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                                <i class="bi bi-link-45deg me-1"></i>{{ __('Generate Payment Link') }}
                                            </button>
                                        </form>
                                    @endif
                                </td>
                                <td class="small text-muted text-nowrap">
                                    {{ $order->created_at?->tz('Asia/Kolkata')?->format('d M Y') ?: '—' }}
                                    <div style="font-size: 0.72rem;">{{ $order->created_at?->tz('Asia/Kolkata')?->format('h:i A') ?: '' }}</div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('admin.prepayment-orders.edit', $order) }}" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-pencil-square"></i> {{ __('Update') }}
                                        </a>
                                        <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Full Order View') }}">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="bi bi-check-circle fs-2 d-block mb-2 text-success opacity-75"></i>
                                    {{ __('No unpaid or prepayment orders found!') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="admin-pagination-wrap">{{ $orders->links() }}</div>

    @push('scripts')
    <script>
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.js-copy-link');
        if (!btn) return;
        var link = btn.getAttribute('data-link') || '';
        if (!link) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(link).then(function () {
                var orig = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check-lg"></i>';
                setTimeout(function () { btn.innerHTML = orig; }, 1600);
            });
        } else {
            var tmp = document.createElement('input');
            tmp.value = link;
            document.body.appendChild(tmp);
            tmp.select();
            document.execCommand('copy');
            document.body.removeChild(tmp);
        }
    });
    </script>
    @endpush
@endsection
