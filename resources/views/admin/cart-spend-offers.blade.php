@extends('layouts.admin')

@section('title', __('Cart spend offers'))
@section('page_subtitle', __('Customers see “add ₹X more to get Y% off” in the cart and at checkout.'))

@section('content')
    <div class="card border-0 shadow-sm admin-data-card mb-4">
        <div class="card-header">
            <span class="admin-data-card__title d-block">{{ __('Display settings') }}</span>
            <span class="admin-data-card__meta">{{ __('Turn the progress bar on or off and set the heading.') }}</span>
        </div>
        <div class="card-body">
            <form method="post" action="{{ route('admin.cart-spend-offers.settings') }}" class="row g-3 align-items-end">
                @csrf
                @method('PATCH')
                <div class="col-md-5">
                    <label class="form-label small mb-1">{{ __('Heading') }}</label>
                    <input name="heading" class="form-control" value="{{ old('heading', $heading) }}" placeholder="{{ __('Buy More, Save More') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">{{ __('Status') }}</label>
                    <select name="enabled" class="form-select">
                        <option value="1" @selected(old('enabled', $enabled ? '1' : '0') == '1')>{{ __('Enabled') }}</option>
                        <option value="0" @selected(old('enabled', $enabled ? '1' : '0') == '0')>{{ __('Disabled') }}</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <button class="btn btn-primary">{{ __('Save settings') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm admin-data-card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <span class="admin-data-card__title d-block">{{ __('Spend tiers') }}</span>
                <span class="admin-data-card__meta">{{ __('Example: cart ₹300 shows “add items to ₹500 and get 10% off”. At ₹500 it shows the next tier.') }}</span>
            </div>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addSpendTierModal">{{ __('Add tier') }}</button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('Cart total from (₹)') }}</th>
                            <th>{{ __('Discount') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="text-end">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($tiers as $tier)
                            <tr>
                                <td class="fw-semibold">₹{{ number_format((float) $tier->min_amount, 2) }}</td>
                                <td>{{ rtrim(rtrim(number_format((float) $tier->discount_percent, 2), '0'), '.') }}%</td>
                                <td>
                                    @if($tier->is_active)
                                        <span class="admin-chip admin-chip--success">{{ __('Enabled') }}</span>
                                    @else
                                        <span class="admin-chip admin-chip--muted">{{ __('Disabled') }}</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editSpendTier{{ $tier->id }}">{{ __('Edit') }}</button>
                                        <form method="post" action="{{ route('admin.cart-spend-offers.toggle', $tier) }}" class="d-inline">@csrf
                                            <button class="btn btn-sm btn-outline-secondary">{{ $tier->is_active ? __('Disable') : __('Enable') }}</button>
                                        </form>
                                        <form method="post" action="{{ route('admin.cart-spend-offers.destroy', $tier) }}" class="d-inline" onsubmit="return confirm({{ json_encode(__('Delete this tier?')) }})">@csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <div class="modal fade" id="editSpendTier{{ $tier->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <form method="post" action="{{ route('admin.cart-spend-offers.update', $tier) }}">
                                            @csrf
                                            @method('PATCH')
                                            <div class="modal-header">
                                                <h5 class="modal-title">{{ __('Edit tier') }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="mb-3">
                                                    <label class="form-label">{{ __('Minimum cart amount (₹)') }}</label>
                                                    <input type="number" step="0.01" min="1" name="min_amount" class="form-control" required value="{{ $tier->min_amount }}">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">{{ __('Discount percent') }}</label>
                                                    <input type="number" step="0.01" min="0.01" max="90" name="discount_percent" class="form-control" required value="{{ $tier->discount_percent }}">
                                                </div>
                                                <select name="is_active" class="form-select">
                                                    <option value="1" @selected($tier->is_active)>{{ __('Enabled') }}</option>
                                                    <option value="0" @selected(! $tier->is_active)>{{ __('Disabled') }}</option>
                                                </select>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                                <button class="btn btn-primary">{{ __('Save') }}</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">{{ __('No spend tiers yet. Add one, e.g. ₹500 → 10% off.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addSpendTierModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" action="{{ route('admin.cart-spend-offers.store') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">{{ __('Add spend tier') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">{{ __('Minimum cart amount (₹)') }}</label>
                            <input type="number" step="0.01" min="1" name="min_amount" class="form-control" required placeholder="500">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Discount percent') }}</label>
                            <input type="number" step="0.01" min="0.01" max="90" name="discount_percent" class="form-control" required placeholder="10">
                            <div class="form-text">{{ __('When the cart reaches this amount, this percent is applied automatically.') }}</div>
                        </div>
                        <input type="hidden" name="is_active" value="1">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button class="btn btn-primary">{{ __('Add') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
