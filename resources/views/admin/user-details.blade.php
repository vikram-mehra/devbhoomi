@extends('layouts.admin')

@section('title', __('Customer: ') . $user->name)
@section('page_subtitle', __('Detailed customer information, contact details, saved addresses, and order history.'))

@section('content')
    <div class="mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <a href="{{ route('admin.users.customers') }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>{{ __('Back to Customers') }}</span>
        </a>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.orders.index', ['user_id' => $user->id]) }}" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1">
                <i class="bi bi-bag-check"></i>
                <span>{{ __('All Orders of this Customer') }}</span>
                <span class="badge bg-white text-primary ms-1">{{ $ordersCount }}</span>
            </a>
        </div>
    </div>

    {{-- Customer Summary Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary" style="width: 48px; height: 48px; font-size: 1.3rem;">
                        <i class="bi bi-bag-check-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">{{ __('Total Orders') }}</div>
                        <h4 class="mb-0 fw-bold">{{ $ordersCount }}</h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center bg-success bg-opacity-10 text-success" style="width: 48px; height: 48px; font-size: 1.3rem;">
                        <i class="bi bi-currency-rupee"></i>
                    </div>
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">{{ __('Total Spent') }}</div>
                        <h4 class="mb-0 fw-bold">₹{{ number_format($totalSpent, 2) }}</h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center bg-warning bg-opacity-10 text-warning" style="width: 48px; height: 48px; font-size: 1.3rem;">
                        <i class="bi bi-wallet2"></i>
                    </div>
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">{{ __('Wallet Balance') }}</div>
                        <h4 class="mb-0 fw-bold">₹{{ number_format((float) ($user->wallet_balance ?? 0), 2) }}</h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center bg-info bg-opacity-10 text-info" style="width: 48px; height: 48px; font-size: 1.3rem;">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted small text-uppercase fw-semibold">{{ __('Saved Addresses') }}</div>
                        <h4 class="mb-0 fw-bold">{{ $user->addresses->count() }}</h4>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        {{-- Profile Card --}}
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between">
                    <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-person-circle text-primary"></i>
                        {{ __('Customer Profile') }}
                    </h6>
                    <span class="badge bg-secondary">{{ ucfirst($user->role ?? 'user') }}</span>
                </div>
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom">
                        <div class="rounded-circle bg-light border text-primary d-flex align-items-center justify-content-center fw-bold fs-4" style="width: 60px; height: 60px;">
                            {{ strtoupper(substr($user->name ?: 'U', 0, 1)) }}
                        </div>
                        <div>
                            <h5 class="mb-1 fw-bold">{{ $user->name ?: __('Unnamed Customer') }}</h5>
                            <span class="text-muted small">{{ __('Customer ID: #') . $user->id }}</span>
                            @if($user->account_status)
                                <div class="mt-1">
                                    <span class="badge {{ $user->account_status === 'active' ? 'bg-success' : 'bg-secondary' }}">
                                        {{ ucfirst($user->account_status) }}
                                    </span>
                                </div>
                            @endif
                        </div>
                    </div>

                    <dl class="row mb-0">
                        <dt class="col-sm-4 text-muted small fw-medium">{{ __('Email') }}</dt>
                        <dd class="col-sm-8 mb-3">
                            <span class="fw-semibold">{{ $user->email }}</span>
                            @if($user->email_verified_at)
                                <span class="badge bg-success-subtle text-success border border-success-subtle ms-1" title="{{ $user->email_verified_at->format('M d, Y H:i') }}">
                                    <i class="bi bi-check2"></i> {{ __('Verified') }}
                                </span>
                            @else
                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle ms-1">
                                    {{ __('Unverified') }}
                                </span>
                            @endif
                        </dd>

                        <dt class="col-sm-4 text-muted small fw-medium">{{ __('Phone') }}</dt>
                        <dd class="col-sm-8 mb-3">
                            @if($user->phone)
                                <span class="fw-semibold">{{ $user->phone }}</span>
                                @if($user->phone_verified_at)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle ms-1">
                                        <i class="bi bi-check2"></i> {{ __('Verified') }}
                                    </span>
                                @endif
                            @else
                                <span class="text-muted">{{ __('Not provided') }}</span>
                            @endif
                        </dd>

                        <dt class="col-sm-4 text-muted small fw-medium">{{ __('Registered On') }}</dt>
                        <dd class="col-sm-8 mb-3">
                            {{ $user->created_at ? $user->created_at->format('d M Y, h:i A') : 'N/A' }}
                            @if($user->created_at)
                                <div class="text-muted small">({{ $user->created_at->diffForHumans() }})</div>
                            @endif
                        </dd>

                        @if($user->google_id)
                            <dt class="col-sm-4 text-muted small fw-medium">{{ __('Social Login') }}</dt>
                            <dd class="col-sm-8 mb-3">
                                <span class="badge bg-light text-dark border">
                                    <i class="bi bi-google me-1 text-danger"></i> {{ __('Google Account') }}
                                </span>
                            </dd>
                        @endif

                        <dt class="col-sm-4 text-muted small fw-medium">{{ __('Last Updated') }}</dt>
                        <dd class="col-sm-8 mb-0">
                            {{ $user->updated_at ? $user->updated_at->format('d M Y, h:i A') : 'N/A' }}
                        </dd>
                    </dl>
                </div>
            </div>
        </div>

        {{-- Address Details Card --}}
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between">
                    <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-geo-alt text-danger"></i>
                        {{ __('Customer Addresses') }}
                    </h6>
                    <span class="badge bg-light text-secondary border">
                        {{ $user->addresses->count() }} {{ __('Saved') }}
                    </span>
                </div>
                <div class="card-body p-3">
                    @if($user->addresses->isNotEmpty())
                        <div class="row g-3">
                            @foreach($user->addresses as $addr)
                                <div class="col-md-6">
                                    <div class="p-3 rounded border h-100 position-relative {{ $addr->is_default ? 'border-primary bg-primary bg-opacity-10' : 'bg-light' }}">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <span class="badge {{ $addr->is_default ? 'bg-primary' : 'bg-secondary' }}">
                                                {{ strtoupper($addr->label ?: 'Address') }}
                                            </span>
                                            @if($addr->is_default)
                                                <span class="badge bg-success-subtle text-success border border-success-subtle small">
                                                    <i class="bi bi-star-fill me-1"></i>{{ __('Default Address') }}
                                                </span>
                                            @endif
                                        </div>
                                        <div class="fw-bold text-dark mb-1">{{ $addr->name ?: $user->name }}</div>
                                        <div class="text-muted small mb-2">
                                            @if($addr->phone)
                                                <i class="bi bi-telephone me-1"></i>{{ $addr->phone }}<br>
                                            @endif
                                            <i class="bi bi-pin-map me-1"></i>
                                            {{ $addr->line1 }}
                                            @if($addr->line2), {{ $addr->line2 }} @endif
                                            <br>
                                            <strong>{{ $addr->city }}, {{ $addr->state }} - {{ $addr->pincode }}</strong>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        {{-- Fallback: Check if user has orders with shipping addresses --}}
                        @php
                            $orderAddresses = $user->orders->pluck('shippingAddress')->filter()->unique(fn($a) => $a->line1.$a->pincode);
                        @endphp
                        @if($orderAddresses->isNotEmpty())
                            <div class="alert alert-info py-2 small mb-3">
                                <i class="bi bi-info-circle me-1"></i>
                                {{ __('No addresses in address book. Showing delivery addresses used in recent orders:') }}
                            </div>
                            <div class="row g-3">
                                @foreach($orderAddresses as $shippingAddr)
                                    <div class="col-md-6">
                                        <div class="p-3 rounded border bg-light h-100">
                                            <span class="badge bg-secondary mb-2">{{ __('From Order #') . $shippingAddr->order?->order_number }}</span>
                                            <div class="fw-bold text-dark mb-1">{{ $shippingAddr->name ?: $user->name }}</div>
                                            <div class="text-muted small">
                                                @if($shippingAddr->phone)
                                                    <i class="bi bi-telephone me-1"></i>{{ $shippingAddr->phone }}<br>
                                                @endif
                                                @if($shippingAddr->email)
                                                    <i class="bi bi-envelope me-1"></i>{{ $shippingAddr->email }}<br>
                                                @endif
                                                <i class="bi bi-pin-map me-1"></i>
                                                {{ $shippingAddr->line1 }}
                                                @if($shippingAddr->line2), {{ $shippingAddr->line2 }} @endif
                                                <br>
                                                <strong>{{ $shippingAddr->city }}, {{ $shippingAddr->state }} - {{ $shippingAddr->pincode }}</strong>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="text-center py-4 text-muted">
                                <i class="bi bi-geo-alt display-6 d-block mb-2 text-secondary opacity-50"></i>
                                <p class="mb-0">{{ __('No address has been added or used by this customer yet.') }}</p>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Recent Orders Section --}}
    <div class="card border-0 shadow-sm admin-data-card mb-4">
        <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between">
            <div>
                <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-clock-history text-primary"></i>
                    {{ __('Recent Orders') }}
                </h6>
                <span class="admin-data-card__meta small text-muted">
                    {{ __('Showing up to 10 latest orders placed by this customer.') }}
                </span>
            </div>
            @if($ordersCount > 10)
                <a href="{{ route('admin.orders.index', ['user_id' => $user->id]) }}" class="btn btn-sm btn-outline-primary">
                    {{ __('View all :count orders', ['count' => $ordersCount]) }} &rarr;
                </a>
            @endif
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('Order #') }}</th>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Items') }}</th>
                            <th>{{ __('Total') }}</th>
                            <th>{{ __('Payment') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="text-end">{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($user->orders as $order)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.orders.show', $order) }}" class="fw-semibold text-primary text-decoration-none">
                                        #{{ $order->order_number }}
                                    </a>
                                </td>
                                <td>
                                    <div class="small fw-semibold">{{ $order->created_at ? $order->created_at->format('d M Y') : 'N/A' }}</div>
                                    <div class="text-muted small">{{ $order->created_at ? $order->created_at->format('h:i A') : '' }}</div>
                                </td>
                                <td>
                                    <div class="small">
                                        <span class="badge bg-light text-dark border">{{ $order->items->count() }} {{ __('item(s)') }}</span>
                                        @if($order->items->isNotEmpty())
                                            <span class="text-muted ms-1">{{ Str::limit($order->items->first()->product_name ?: ($order->items->first()->variant?->product?->name ?? 'Product'), 25) }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <span class="fw-bold">₹{{ number_format((float) $order->total, 2) }}</span>
                                </td>
                                <td>
                                    <div>
                                        <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : ($order->payment_status === 'failed' ? 'bg-danger' : 'bg-warning text-dark') }}">
                                            {{ ucfirst($order->payment_status ?? 'pending') }}
                                        </span>
                                    </div>
                                    <div class="text-muted small text-uppercase mt-1">{{ $order->payment_method ?: 'N/A' }}</div>
                                </td>
                                <td>
                                    @php
                                        $badgeClass = match($order->status) {
                                            'delivered' => 'bg-success',
                                            'shipped' => 'bg-info text-dark',
                                            'packed' => 'bg-info',
                                            'processing' => 'bg-primary',
                                            'confirmed' => 'bg-secondary',
                                            'cancelled' => 'bg-danger',
                                            default => 'bg-warning text-dark'
                                        };
                                    @endphp
                                    <span class="badge {{ $badgeClass }}">{{ ucfirst($order->status) }}</span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-eye"></i>
                                        <span>{{ __('View Order') }}</span>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    {{ __('No orders placed yet by this customer.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
