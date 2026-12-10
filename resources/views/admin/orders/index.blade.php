@extends('layouts.admin')

@section('title', __('Order Management'))
@section('page_subtitle', __('Track, filter, and manage customer orders in one place.'))

@php
    $statusClasses = [
        'delivered' => 'success',
        'pending' => 'warning',
        'processing' => 'primary',
        'packed' => 'info',
        'cancelled' => 'danger',
        'confirmed' => 'info',
        'shipped' => 'secondary',
        'returned' => 'dark',
    ];
@endphp

@section('content')
    @if(session('courier_shipment_summary'))
        @include('admin.orders.partials.shipment-summary', ['summary' => session('courier_shipment_summary')])
    @endif
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg">
            <div class="admin-stat-card h-100"><div class="admin-stat-card__label">Total Orders</div><div class="admin-stat-card__value">{{ number_format($stats['total_orders']) }}</div></div>
        </div>
        <div class="col-6 col-lg">
            <div class="admin-stat-card h-100"><div class="admin-stat-card__label">Pending Orders</div><div class="admin-stat-card__value">{{ number_format($stats['pending_orders']) }}</div></div>
        </div>
        <div class="col-6 col-lg">
            <div class="admin-stat-card h-100"><div class="admin-stat-card__label">Delivered Orders</div><div class="admin-stat-card__value">{{ number_format($stats['delivered_orders']) }}</div></div>
        </div>
        <div class="col-6 col-lg">
            <div class="admin-stat-card h-100"><div class="admin-stat-card__label">Total Revenue</div><div class="admin-stat-card__value">₹{{ number_format($stats['total_revenue'], 2) }}</div></div>
        </div>
        <div class="col-6 col-lg">
            <div class="admin-stat-card h-100"><div class="admin-stat-card__label">Today Orders</div><div class="admin-stat-card__value">{{ number_format($stats['today_orders']) }}</div></div>
        </div>
    </div>

    @if(!empty($filteredUser))
        <div class="alert alert-info py-2 px-3 d-flex align-items-center justify-content-between mb-3 rounded-3 border-0 shadow-sm">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-funnel-fill text-primary"></i>
                <span>{{ __('Showing orders for customer:') }} <strong>{{ $filteredUser->name }}</strong> ({{ $filteredUser->email }})</span>
            </div>
            <a href="{{ route('admin.orders.index') }}" class="btn btn-sm btn-outline-dark rounded-pill py-0 px-2">{{ __('Clear Filter') }}</a>
        </div>
    @endif

    <div class="card border-0 shadow-sm admin-data-card mb-3">
        <div class="card-body">
            <form method="get" id="ordersFilterForm" action="{{ route('admin.orders.index') }}" class="row g-2 align-items-end">
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">Order Number</label>
                    <input type="text" class="form-control" name="order_id" value="{{ request('order_id') }}" placeholder="Order Number">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">Customer Name</label>
                    <input type="text" class="form-control" name="customer_name" value="{{ request('customer_name') }}" placeholder="Customer Name">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">Mobile Number</label>
                    <input type="text" class="form-control" name="mobile" value="{{ request('mobile') }}" placeholder="Mobile Number">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">Payment Status</label>
                    <select class="form-select" name="payment_status">
                        <option value="">All (Paid &amp; Refunded)</option>
                        <option value="paid" @selected(request('payment_status') === 'paid')>{{ __('Paid') }}</option>
                        <option value="refunded" @selected(request('payment_status') === 'refunded')>{{ __('Refunded') }}</option>
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">From</label>
                    <input type="date" class="form-control" name="date_from" value="{{ request('date_from') }}">
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-muted mb-1">To</label>
                    <input type="date" class="form-control" name="date_to" value="{{ request('date_to') }}">
                </div>
                <div class="col-12">
                    <div class="d-flex flex-wrap gap-2 pt-xl-1">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Apply</button>
                        <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary">Reset</a>
                        <a href="{{ route('admin.orders.export', ['type' => 'csv'] + request()->query()) }}" class="btn btn-outline-success">Export CSV</a>
                        <a href="{{ route('admin.orders.export', ['type' => 'excel'] + request()->query()) }}" class="btn btn-outline-success">Export Excel</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <form method="post" action="{{ route('admin.orders.bulk-status') }}" class="card border-0 shadow-sm admin-data-card admin-orders-card mb-4" data-orders-bulk-form>
        @csrf
        <input type="hidden" name="status" id="bulkOrderStatus" value="{{ request('order_status') }}">
        <div class="card-header admin-orders-toolbar">
            <strong class="admin-orders-toolbar__title">Orders</strong>
            <div class="admin-orders-toolbar__row">
                <div class="admin-status-search" data-admin-status-search>
                    <label class="visually-hidden" for="orderStatusSearch">{{ __('Search status') }}</label>
                    <select id="orderStatusSearch" name="order_status" form="ordersFilterForm" class="form-select form-select-sm admin-status-search__native" aria-label="{{ __('Search status') }}">
                        <option value="">{{ __('Search status') }}</option>
                        @foreach(\App\Models\Order::adminStatusOptions() as $k => $v)
                            <option value="{{ $k }}" @selected(request('order_status') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                    <div class="admin-status-search__enhanced" hidden>
                        <button type="button" class="form-select form-select-sm admin-status-search__toggle" aria-expanded="false" aria-haspopup="listbox">
                            <span class="admin-status-search__label">
                                {{ request()->filled('order_status') ? \App\Models\Order::statusLabel(request('order_status')) : __('Search status') }}
                            </span>
                        </button>
                        <div class="admin-status-search__menu" hidden>
                            <input type="search" class="form-control form-control-sm admin-status-search__input" placeholder="{{ __('Search status…') }}" autocomplete="off" aria-label="{{ __('Search status') }}">
                            <div class="admin-status-search__list" role="listbox">
                                <button type="button" class="admin-status-search__option{{ ! request()->filled('order_status') ? ' is-active' : '' }}" role="option" data-value="" data-label="{{ __('Search status') }}">{{ __('All statuses') }}</button>
                                @foreach(\App\Models\Order::adminStatusOptions() as $k => $v)
                                    <button type="button" class="admin-status-search__option{{ request('order_status') === $k ? ' is-active' : '' }}" role="option" data-value="{{ $k }}" data-label="{{ $v }}">{{ $v }}</button>
                                @endforeach
                            </div>
                            <div class="admin-status-search__empty" hidden>{{ __('No status found.') }}</div>
                        </div>
                    </div>
                </div>
                <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap" data-update-selected>Update Selected</button>
                <button type="submit" formaction="{{ route('admin.orders.bulk-shipping') }}" class="btn btn-sm btn-outline-success text-nowrap">Save Shipping Selected</button>
                @if(!empty($couriers))
                    <div class="d-inline-flex align-items-center flex-nowrap gap-2 ms-lg-2 ps-lg-2 border-start">
                        <span class="small text-muted text-nowrap" data-selected-count>Selected: 0 orders</span>
                        <div class="input-group input-group-sm flex-nowrap" style="width: auto;">
                            <select name="courier" class="form-select form-select-sm text-nowrap" style="min-width: 9.5rem; width: auto;" data-courier-select>
                                <option value="">{{ __('Select Courier') }}</option>
                                @foreach($couriers as $key => $name)
                                    <option value="{{ $key }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm btn-primary text-nowrap" formaction="{{ route('admin.orders.shipments.store') }}" data-create-shipment>
                                <i class="bi bi-truck me-1"></i>{{ __('Create Shipment') }}
                            </button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 admin-table">
                <thead>
                    <tr>
                        <th style="width: 2.5rem;"><input type="checkbox" data-select-all-orders onclick="document.querySelectorAll('.order-checkbox').forEach(cb=>cb.checked=this.checked)"></th>
                        <th>Order Number</th>
                        <th>Customer Name</th>
                        <th>Shipping address</th>
                        <th>Products</th>
                        <th>Total Amount</th>
                        <th>Payment Status</th>
                        <th>Order Status</th>
                        <th>Shipment</th>
                        <th>Courier Name</th>
                        <th>AWB / Tracking ID</th>
                        <th>Order Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $o)
                        @php
                            $shipment = $o->latestShipment;
                            $shipStatus = $shipment?->status;
                        @endphp
                        <tr>
                            <td><input class="order-checkbox" type="checkbox" name="order_ids[]" value="{{ $o->id }}"></td>
                            <td class="fw-semibold text-nowrap">
                                <a href="{{ route('admin.orders.show', $o) }}" class="fw-semibold text-decoration-none">{{ $o->order_number }}</a>
                            </td>
                            <td>{{ $o->customer_name ?: ($o->user->name ?? 'N/A') }}</td>
                            <td class="small" style="min-width: 11rem;">
                                {{ $o->shippingAddress?->fullAddress() ?: implode(', ', $o->shippingAddressLines()) }}
                            </td>
                            <td class="small" style="min-width: 9rem;">
                                {{ $o->items->pluck('product_name')->filter()->take(2)->implode(', ') ?: '—' }}
                                @if($o->items->count() > 2)
                                    <span class="text-muted">+{{ $o->items->count() - 2 }}</span>
                                @endif
                            </td>
                            <td class="fw-semibold text-nowrap">₹{{ number_format((float) $o->total, 2) }}</td>
                            <td><span class="badge bg-{{ $o->payment_status === 'paid' ? 'success' : ($o->payment_status === 'failed' ? 'danger' : 'warning text-dark') }}">{{ ucfirst((string) $o->payment_status) }}</span></td>
                            <td><span class="badge bg-{{ $statusClasses[$o->status] ?? 'secondary' }}">{{ \App\Models\Order::statusLabel($o->status) }}</span></td>
                            <td>
                                @if($shipment)
                                    @php
                                        $shipBadge = match ((string) $shipStatus) {
                                            'failed', 'cancelled' => 'danger',
                                            'delivered' => 'success',
                                            'out_for_delivery' => 'primary',
                                            'in_transit', 'picked_up' => 'info',
                                            'rto' => 'warning text-dark',
                                            default => 'secondary',
                                        };
                                    @endphp
                                    <span class="badge bg-{{ $shipBadge }}">{{ $shipment->statusLabel() }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                <input type="text" name="courier_name[{{ $o->id }}]" value="{{ old('courier_name.'.$o->id, $shipment?->partnerLabel() ?: $o->courier_name) }}" class="form-control form-control-sm" style="min-width: 120px;">
                            </td>
                            <td>
                                <input type="text" name="tracking_id[{{ $o->id }}]" value="{{ old('tracking_id.'.$o->id, $shipment?->trackingNumber() ?: $o->tracking_id) }}" class="form-control form-control-sm" style="min-width: 120px;">
                            </td>
                            <td class="text-nowrap">{{ $o->created_at?->format('d M Y, h:i A') }}</td>
                            <td class="text-nowrap">
                                <a href="{{ route('admin.orders.show', $o) }}" class="btn btn-sm btn-outline-dark">View</a>
                                <a href="{{ route('admin.orders.shipments.show', $o) }}" class="btn btn-sm btn-outline-secondary">Ship</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="13" class="text-center py-5 text-muted">No orders found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->total() > 0)
            <div class="card-footer bg-white border-top py-3">
                <div class="d-flex flex-column flex-lg-row align-items-stretch align-items-lg-center justify-content-between gap-3">
                    <div class="small text-muted text-center text-lg-start">
                        {{ __('Showing :from–:to of :total orders', [
                            'from' => $orders->firstItem(),
                            'to' => $orders->lastItem(),
                            'total' => number_format($orders->total()),
                        ]) }}
                        @if ($orders->hasPages())
                            · {{ __('Page :current of :last', ['current' => $orders->currentPage(), 'last' => $orders->lastPage()]) }}
                        @endif
                    </div>
                    @if ($orders->hasPages())
                        <div class="admin-pagination-wrap mt-0 pt-0 pb-0">
                            {{ $orders->links('admin.components.pagination-advanced') }}
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </form>
@endsection

@push('scripts')
<script>
(function () {
    var root = document.querySelector('[data-admin-status-search]');
    if (!root) return;
    var native = root.querySelector('.admin-status-search__native');
    var enhanced = root.querySelector('.admin-status-search__enhanced');
    var toggle = root.querySelector('.admin-status-search__toggle');
    var menu = root.querySelector('.admin-status-search__menu');
    var input = root.querySelector('.admin-status-search__input');
    var empty = root.querySelector('.admin-status-search__empty');
    var label = root.querySelector('.admin-status-search__label');
    var options = Array.prototype.slice.call(root.querySelectorAll('.admin-status-search__option'));
    if (!toggle || !menu || !input) return;
    if (enhanced) enhanced.hidden = false;
    if (native) native.hidden = true;
    root.classList.add('is-enhanced');

    function isOpen() {
        return !menu.hidden;
    }
    function openMenu() {
        menu.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        root.classList.add('is-open');
        input.value = '';
        filterOptions('');
        setTimeout(function () { input.focus(); }, 0);
    }
    function closeMenu() {
        menu.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        root.classList.remove('is-open');
    }
    function filterOptions(query) {
        var q = (query || '').toLowerCase().trim();
        var visible = 0;
        options.forEach(function (btn) {
            var text = (btn.getAttribute('data-label') || btn.textContent || '').toLowerCase();
            var show = !q || text.indexOf(q) !== -1;
            btn.hidden = !show;
            if (show) visible += 1;
        });
        if (empty) empty.hidden = visible > 0;
    }
    function syncBulkStatus(value) {
        var bulk = document.getElementById('bulkOrderStatus');
        if (bulk) bulk.value = value || '';
    }
    function applyStatus(value, text) {
        if (native) native.value = value || '';
        if (label) label.textContent = text || @json(__('Search status'));
        syncBulkStatus(value);
        closeMenu();
    }
    if (native) {
        native.addEventListener('change', function () {
            syncBulkStatus(native.value);
        });
        syncBulkStatus(native.value);
    }

    toggle.addEventListener('click', function (e) {
        e.preventDefault();
        if (isOpen()) closeMenu(); else openMenu();
    });
    input.addEventListener('input', function () {
        filterOptions(input.value);
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            e.preventDefault();
            closeMenu();
            toggle.focus();
            return;
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            e.stopPropagation();
            var first = options.find(function (btn) { return !btn.hidden; });
            if (first) applyStatus(first.getAttribute('data-value'), first.getAttribute('data-label'));
        }
    });
    options.forEach(function (btn) {
        btn.addEventListener('click', function () {
            applyStatus(btn.getAttribute('data-value'), btn.getAttribute('data-label'));
        });
    });
    document.addEventListener('click', function (e) {
        if (!root.contains(e.target)) closeMenu();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && isOpen()) closeMenu();
    });
})();
(function () {
    var countEl = document.querySelector('[data-selected-count]');
    var courier = document.querySelector('[data-courier-select]');
    var createBtn = document.querySelector('[data-create-shipment]');
    function boxes() {
        return Array.prototype.slice.call(document.querySelectorAll('.order-checkbox'));
    }
    function selected() {
        return boxes().filter(function (cb) { return cb.checked; });
    }
    function refresh() {
        if (!countEl) return;
        var n = selected().length;
        countEl.textContent = 'Selected: ' + n + ' order' + (n === 1 ? '' : 's');
    }
    document.addEventListener('change', function (e) {
        if (e.target && (e.target.classList.contains('order-checkbox') || e.target.hasAttribute('data-select-all-orders'))) {
            refresh();
        }
    });
    refresh();
    var updateBtn = document.querySelector('[data-update-selected]');
    if (updateBtn) {
        updateBtn.addEventListener('click', function (e) {
            var n = selected().length;
            var statusEl = document.getElementById('bulkOrderStatus');
            var nativeStatus = document.getElementById('orderStatusSearch');
            var status = (statusEl && statusEl.value) || (nativeStatus && nativeStatus.value) || '';
            if (statusEl) statusEl.value = status;
            if (!n) {
                e.preventDefault();
                alert('Select at least one order.');
                return;
            }
            if (!status) {
                e.preventDefault();
                alert('Choose a status, then click Update Selected.');
                return;
            }
            var statusLabel = nativeStatus && nativeStatus.selectedOptions[0]
                ? nativeStatus.selectedOptions[0].text
                : status;
            if (!confirm('Set ' + n + ' selected order' + (n === 1 ? '' : 's') + ' to “' + statusLabel + '”?')) {
                e.preventDefault();
            }
        });
    }
    if (createBtn) {
        createBtn.addEventListener('click', function (e) {
            var n = selected().length;
            var partner = courier ? (courier.options[courier.selectedIndex] ? courier.options[courier.selectedIndex].text : '') : '';
            if (!n) {
                e.preventDefault();
                alert('Select at least one order.');
                return;
            }
            if (!courier || !courier.value) {
                e.preventDefault();
                alert('Select a courier partner.');
                return;
            }
            if (!confirm('Create shipments for ' + n + ' selected order' + (n === 1 ? '' : 's') + ' using ' + partner + '?')) {
                e.preventDefault();
            }
        });
    }
})();
</script>
@endpush
