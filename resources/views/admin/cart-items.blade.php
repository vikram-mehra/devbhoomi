@extends('layouts.admin')

@section('title', __('Customer Cart Products'))
@section('page_subtitle', __('Monitor which customers currently have products added to their carts.'))

@section('content')
    {{-- Summary Metric Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="admin-stat-card h-100">
                <div class="admin-stat-card__label">{{ __('Total Cart Lines') }}</div>
                <div class="admin-stat-card__value text-primary">{{ number_format($stats['total_items']) }}</div>
                <div class="small text-muted mt-1">{{ __('Products in active carts') }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="admin-stat-card h-100">
                <div class="admin-stat-card__label">{{ __('Customers & Visitors') }}</div>
                <div class="admin-stat-card__value text-info">{{ number_format($stats['total_customers']) }}</div>
                <div class="small text-muted mt-1">{{ $stats['total_registered'] ?? 0 }} {{ __('registered') }} · {{ $stats['total_guests'] ?? 0 }} {{ __('guests') }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="admin-stat-card h-100">
                <div class="admin-stat-card__label">{{ __('Total Units Added') }}</div>
                <div class="admin-stat-card__value text-success">{{ number_format($stats['total_units']) }}</div>
                <div class="small text-muted mt-1">{{ __('Total quantity of items') }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="admin-stat-card h-100">
                <div class="admin-stat-card__label">{{ __('Potential Cart Value') }}</div>
                <div class="admin-stat-card__value text-dark">₹{{ number_format($stats['total_cart_value'], 2) }}</div>
                <div class="small text-muted mt-1">{{ __('Estimated total cart value') }}</div>
            </div>
        </div>
    </div>

    {{-- Filter Alert if filtered by single user --}}
    @if(!empty($filteredUser))
        <div class="alert alert-info py-2 px-3 d-flex align-items-center justify-content-between mb-3 rounded-3 border-0 shadow-sm">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-funnel-fill text-primary"></i>
                <span>{{ __('Showing cart items for customer:') }} <strong>{{ $filteredUser->name }}</strong> ({{ $filteredUser->email }})</span>
            </div>
            <a href="{{ route('admin.cart-items.index') }}" class="btn btn-sm btn-outline-dark rounded-pill py-0 px-2">{{ __('Clear Customer Filter') }}</a>
        </div>
    @endif

    {{-- Filter Bar --}}
    <div class="card border-0 shadow-sm admin-data-card mb-3">
        <div class="card-body p-3">
            <form method="get" id="cartItemsFilterForm" action="{{ route('admin.cart-items.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-4 col-xl-3">
                    <label class="form-label small text-muted mb-1">{{ __('Search Customer / Product') }}</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" class="form-control border-start-0" name="search" value="{{ $search }}" placeholder="{{ __('Name, email, phone, product, SKU...') }}">
                    </div>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('From Date') }}</label>
                    <input type="date" class="form-control" name="date_from" id="filterDateFrom" value="{{ $dateFrom }}">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('To Date') }}</label>
                    <input type="date" class="form-control" name="date_to" id="filterDateTo" value="{{ $dateTo }}">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('Date Type') }}</label>
                    <select class="form-select" name="date_field">
                        <option value="updated_at" @selected($dateField === 'updated_at')>{{ __('Last Updated / Active') }}</option>
                        <option value="created_at" @selected($dateField === 'created_at')>{{ __('First Added Date') }}</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-muted mb-1">{{ __('Customer Type') }}</label>
                    <select class="form-select" name="customer_type">
                        <option value="all" @selected(($customerType ?? 'all') === 'all')>{{ __('All (Registered + Guests)') }}</option>
                        <option value="registered" @selected(($customerType ?? '') === 'registered')>{{ __('Registered Users Only') }}</option>
                        <option value="guest" @selected(($customerType ?? '') === 'guest')>{{ __('Guest Visitors Only') }}</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-1">
                    <label class="form-label small text-muted mb-1">{{ __('Sort') }}</label>
                    <select class="form-select" name="sort">
                        <option value="latest" @selected($sort === 'latest')>{{ __('Latest') }}</option>
                        <option value="oldest" @selected($sort === 'oldest')>{{ __('Oldest') }}</option>
                        <option value="qty_desc" @selected($sort === 'qty_desc')>{{ __('Qty (High)') }}</option>
                    </select>
                </div>

                {{-- Quick Date Presets on Left, Buttons on Right Corner --}}
                <div class="col-12 pt-2 border-top mt-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-1 small">
                        <span class="text-muted me-1 fw-semibold">{{ __('Quick Date Presets:') }}</span>
                        <button type="button" class="btn btn-sm btn-light border py-0 px-2 rounded-pill js-quick-date" data-from="{{ now()->toDateString() }}" data-to="{{ now()->toDateString() }}">{{ __('Today') }}</button>
                        <button type="button" class="btn btn-sm btn-light border py-0 px-2 rounded-pill js-quick-date" data-from="{{ now()->subDay()->toDateString() }}" data-to="{{ now()->subDay()->toDateString() }}">{{ __('Yesterday') }}</button>
                        <button type="button" class="btn btn-sm btn-light border py-0 px-2 rounded-pill js-quick-date" data-from="{{ now()->subDays(7)->toDateString() }}" data-to="{{ now()->toDateString() }}">{{ __('Last 7 Days') }}</button>
                        <button type="button" class="btn btn-sm btn-light border py-0 px-2 rounded-pill js-quick-date" data-from="{{ now()->subDays(30)->toDateString() }}" data-to="{{ now()->toDateString() }}">{{ __('Last 30 Days') }}</button>
                        <button type="button" class="btn btn-sm btn-light border py-0 px-2 rounded-pill js-quick-date" data-from="{{ now()->startOfMonth()->toDateString() }}" data-to="{{ now()->toDateString() }}">{{ __('This Month') }}</button>
                        <button type="button" class="btn btn-sm btn-light border py-0 px-2 rounded-pill js-quick-date" data-from="" data-to="">{{ __('All Time') }}</button>
                    </div>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1 text-nowrap px-3" style="white-space: nowrap !important;">
                            <i class="bi bi-funnel"></i>
                            <span>{{ __('Filter') }}</span>
                        </button>
                        @if(request()->anyFilled(['search', 'date_from', 'date_to', 'user_id', 'sort', 'customer_type']) || $dateField !== 'updated_at')
                            <a href="{{ route('admin.cart-items.index') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-1 text-nowrap px-3" style="white-space: nowrap !important;" title="{{ __('Reset Filters') }}">
                                <i class="bi bi-arrow-counterclockwise"></i>
                                <span>{{ __('Reset') }}</span>
                            </a>
                        @endif
                        <a href="{{ route('admin.cart-items.export', request()->query()) }}" class="btn btn-outline-success d-inline-flex align-items-center gap-1 text-nowrap px-3" style="white-space: nowrap !important;" title="{{ __('Export CSV') }}">
                            <i class="bi bi-download"></i>
                            <span>{{ __('Export CSV') }}</span>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Main Data Card & Table --}}
    <div class="card border-0 shadow-sm admin-data-card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <span class="admin-data-card__title d-block">{{ __('Customer Cart Items') }}</span>
                <span class="admin-data-card__meta">
                    {{ __('Showing :from to :to of :total items added by customers.', ['from' => $cartItems->firstItem() ?? 0, 'to' => $cartItems->lastItem() ?? 0, 'total' => $cartItems->total()]) }}
                </span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill px-3 py-2 fw-semibold border" style="background: var(--admin-teal-soft); color: var(--admin-teal-hover); border-color: rgba(13, 148, 136, 0.25) !important;">
                    {{ $cartItems->total() }} {{ __('Items') }}
                </span>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 admin-table">
                    <thead>
                        <tr>
                            <th style="min-width: 220px;">{{ __('Customer') }}</th>
                            <th style="min-width: 260px;">{{ __('Product & Variant') }}</th>
                            <th>{{ __('Stock Status') }}</th>
                            <th class="text-end">{{ __('Unit Price') }}</th>
                            <th class="text-center">{{ __('Qty') }}</th>
                            <th class="text-end">{{ __('Line Total') }}</th>
                            <th style="min-width: 170px;">{{ __('Date Added / Activity') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($cartItems as $item)
                            @php
                                $u = $item->user;
                                $variant = $item->variant;
                                $product = $variant?->product;
                                $price = $variant ? (float) $variant->effectivePrice() : 0.0;
                                $lineTotal = $price * (int) $item->qty;
                                $initial = $u ? strtoupper(mb_substr(trim($u->name ?: $u->email), 0, 1)) : '?';
                                $img = $variant?->variantImageUrl() ?: ($product ? ($product->cardImageUrls()[0] ?? null) : null);
                            @endphp
                            <tr>
                                {{-- Customer Info --}}
                                <td>
                                    @if($u)
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-sm flex-shrink-0" style="width: 38px; height: 38px; background: linear-gradient(135deg, #0d9488, #0f766e); font-size: 14px;">
                                                {{ $initial }}
                                            </div>
                                            <div class="min-w-0">
                                                <div class="fw-semibold text-truncate text-dark" style="max-width: 170px;">
                                                    {{ $u->name ?: __('Anonymous Customer') }}
                                                </div>
                                                <div class="small text-truncate text-muted" style="max-width: 170px;">
                                                    <i class="bi bi-envelope me-1"></i><a href="mailto:{{ $u->email }}" class="text-decoration-none text-muted">{{ $u->email }}</a>
                                                </div>
                                                @if($u->phone)
                                                    <div class="small text-muted d-flex align-items-center gap-1">
                                                        <i class="bi bi-telephone"></i>
                                                        <a href="tel:{{ $u->phone }}" class="text-decoration-none text-muted">{{ $u->phone }}</a>
                                                        <a href="https://api.whatsapp.com/send?phone=91{{ preg_replace('/\D/', '', $u->phone) }}" target="_blank" class="text-success text-decoration-none ms-1" title="{{ __('Chat on WhatsApp') }}">
                                                            <i class="bi bi-whatsapp"></i>
                                                        </a>
                                                    </div>
                                                @endif
                                                <div class="mt-1">
                                                    <a href="{{ route('admin.cart-items.index', ['user_id' => $u->id]) }}" class="badge bg-light text-primary border text-decoration-none" title="{{ __('View all cart items from this customer') }}">
                                                        <i class="bi bi-funnel me-1"></i>{{ __('Filter Customer') }}
                                                    </a>
                                                    <a href="{{ route('admin.orders.index', ['customer_name' => $u->name]) }}" class="badge bg-light text-secondary border text-decoration-none ms-1" title="{{ __('View orders from this customer') }}">
                                                        <i class="bi bi-box-seam me-1"></i>{{ __('Orders') }}
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    @else
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-sm flex-shrink-0" style="width: 38px; height: 38px; background: linear-gradient(135deg, #64748b, #475569); font-size: 14px;">
                                                <i class="bi bi-person-slash"></i>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="d-flex align-items-center gap-1">
                                                    <span class="badge bg-secondary-subtle text-secondary border fw-semibold">{{ __('Guest Visitor') }}</span>
                                                </div>
                                                <div class="small text-truncate text-muted mt-1" style="max-width: 170px;" title="{{ $item->session_id }}">
                                                    <i class="bi bi-fingerprint me-1"></i>{{ \Illuminate\Support\Str::limit($item->session_id, 14) }}
                                                </div>
                                                <div class="mt-1">
                                                    <a href="{{ route('admin.cart-items.index', ['customer_type' => 'guest']) }}" class="badge bg-light text-secondary border text-decoration-none">
                                                        <i class="bi bi-funnel me-1"></i>{{ __('All Guests') }}
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </td>

                                {{-- Product & Variant Info --}}
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="flex-shrink-0 rounded border bg-light overflow-hidden d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                                            @if($img)
                                                <img src="{{ $img }}" alt="" class="w-100 h-100" style="object-fit: cover;">
                                            @else
                                                <i class="bi bi-box-seam text-muted" style="font-size: 20px;"></i>
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            @if($product)
                                                <div class="fw-semibold text-truncate" style="max-width: 220px;">
                                                    <a href="{{ route('product.show', $product->slug) }}" target="_blank" class="text-decoration-none text-dark hover-primary" title="{{ $product->name }}">
                                                        {{ $product->name }}
                                                        <i class="bi bi-box-arrow-up-right small text-muted ms-1" style="font-size: 11px;"></i>
                                                    </a>
                                                </div>
                                            @else
                                                <span class="text-danger small">{{ __('Product deleted') }}</span>
                                            @endif

                                            @if($variant)
                                                <div class="small text-muted text-truncate" style="max-width: 220px;">
                                                    @if($variant->size)
                                                        <span class="badge bg-light text-dark border me-1">{{ $variant->size }}</span>
                                                    @endif
                                                    @if($variant->color)
                                                        <span class="badge bg-light text-dark border me-1">{{ $variant->color }}</span>
                                                    @endif
                                                    @if($variant->sku)
                                                        <span class="text-muted font-monospace" style="font-size: 11px;">SKU: {{ $variant->sku }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                {{-- Stock Status --}}
                                <td>
                                    @if($variant)
                                        @if($variant->stock_qty <= 0)
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                <i class="bi bi-x-circle me-1"></i>{{ __('Out of Stock') }} (0)
                                            </span>
                                        @elseif($variant->stock_qty <= 5)
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                <i class="bi bi-exclamation-triangle me-1"></i>{{ __('Low Stock') }} ({{ $variant->stock_qty }})
                                            </span>
                                        @else
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                <i class="bi bi-check2-circle me-1"></i>{{ __('In Stock') }} ({{ $variant->stock_qty }})
                                            </span>
                                        @endif
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>

                                {{-- Unit Price --}}
                                <td class="text-end fw-semibold">
                                    ₹{{ number_format($price, 2) }}
                                </td>

                                {{-- Quantity --}}
                                <td class="text-center">
                                    <span class="badge bg-secondary-subtle text-secondary-emphasis rounded-pill px-2 py-1 fw-bold">
                                        {{ $item->qty }}
                                    </span>
                                </td>

                                {{-- Line Total --}}
                                <td class="text-end fw-bold text-dark">
                                    ₹{{ number_format($lineTotal, 2) }}
                                </td>

                                {{-- Date Added / Activity --}}
                                <td>
                                    <div class="small fw-semibold text-dark">
                                        {{ $item->updated_at ? $item->updated_at->format('d M Y, h:i A') : '—' }}
                                    </div>
                                    @if($item->updated_at)
                                        <div class="small text-muted">
                                            <i class="bi bi-clock me-1"></i>{{ $item->updated_at->diffForHumans() }}
                                        </div>
                                    @endif
                                    @if($item->created_at && $item->created_at->ne($item->updated_at))
                                        <div class="text-muted font-monospace" style="font-size: 11px;">
                                            {{ __('Added:') }} {{ $item->created_at->format('d M Y') }}
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5">
                                    <div class="d-flex flex-column align-items-center">
                                        <div class="rounded-circle bg-light p-3 mb-2">
                                            <i class="bi bi-cart-x text-muted" style="font-size: 32px;"></i>
                                        </div>
                                        <div class="fw-semibold text-secondary">{{ __('No customer cart items found.') }}</div>
                                        <div class="small text-muted mt-1">{{ __('Try adjusting your date range or search filters.') }}</div>
                                        @if(request()->anyFilled(['search', 'date_from', 'date_to', 'user_id', 'sort']))
                                            <a href="{{ route('admin.cart-items.index') }}" class="btn btn-sm btn-outline-primary mt-3">
                                                <i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Clear All Filters') }}
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($cartItems->hasPages())
            <div class="card-footer bg-white border-top py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="small text-muted">
                    {{ __('Showing page :current of :last', ['current' => $cartItems->currentPage(), 'last' => $cartItems->lastPage()]) }}
                </span>
                <div>
                    {{ $cartItems->links() }}
                </div>
            </div>
        @endif
    </div>

    {{-- Quick Date Presets Script --}}
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var quickDateBtns = document.querySelectorAll('.js-quick-date');
            var fromInput = document.getElementById('filterDateFrom');
            var toInput = document.getElementById('filterDateTo');
            var form = document.getElementById('cartItemsFilterForm');

            quickDateBtns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var from = this.getAttribute('data-from') || '';
                    var to = this.getAttribute('data-to') || '';
                    if (fromInput) fromInput.value = from;
                    if (toInput) toInput.value = to;
                    if (form) form.submit();
                });
            });
        });
    </script>
@endsection
