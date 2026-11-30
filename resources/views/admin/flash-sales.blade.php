@extends('layouts.admin')

@section('title', __('Flash Sales'))
@section('page_subtitle', __('Create and manage percentage-based flash sales on selected products.'))

@push('styles')
<style>
    .flash-sale-modal .modal-dialog { margin: 1.25rem auto; }
    .flash-sale-modal .modal-content { overflow: hidden; }
    .product-select-scroll {
        max-height: 240px;
        overflow-y: auto;
        border: 1px solid var(--bs-border-color, #dee2e6);
        border-radius: 0.375rem;
        padding: 0.5rem;
        background: #fff;
    }
</style>
@endpush

@section('content')
    <div class="card border-0 shadow-sm admin-data-card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <span class="admin-data-card__title d-block">{{ __('Product Flash Sales') }}</span>
                <span class="admin-data-card__meta">{{ __('Products on flash sale receive automatic percentage discounts on all their variants during the scheduled time window.') }}</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge rounded-pill px-3 py-2 fw-semibold border" style="background: var(--admin-teal-soft); color: var(--admin-teal-hover); border-color: rgba(13, 148, 136, 0.25) !important;">{{ $flashSales->total() }}</span>
                <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#createFlashSaleModal">
                    <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
                    <span>{{ __('Create Flash Sale') }}</span>
                </button>
            </div>
        </div>
        <div class="card-body border-bottom py-3">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small mb-1" for="flashSearch">{{ __('Search Product') }}</label>
                    <input type="search" name="q" id="flashSearch" value="{{ $q }}" class="form-control form-control-sm" placeholder="{{ __('Product name or SKU…') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1" for="flashStatus">{{ __('Status') }}</label>
                    <select name="status" id="flashStatus" class="form-select form-select-sm">
                        <option value="">{{ __('All statuses') }}</option>
                        <option value="active" @selected($status === 'active')>{{ __('Active / Live') }}</option>
                        <option value="upcoming" @selected($status === 'upcoming')>{{ __('Upcoming') }}</option>
                        <option value="expired" @selected($status === 'expired')>{{ __('Expired') }}</option>
                        <option value="inactive" @selected($status === 'inactive')>{{ __('Inactive') }}</option>
                    </select>
                </div>
                <div class="col-md-4 d-flex flex-wrap gap-2">
                    <button class="btn btn-sm btn-outline-secondary">{{ __('Apply') }}</button>
                    @if($q !== '' || $status !== '')
                        <a href="{{ route('admin.flash-sales.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Clear') }}</a>
                    @endif
                </div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('Product') }}</th>
                            <th>{{ __('Original Price') }}</th>
                            <th>{{ __('Discount') }}</th>
                            <th>{{ __('Sale Price') }}</th>
                            <th>{{ __('Schedule (Starts / Ends)') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="text-center">{{ __('Active') }}</th>
                            <th class="text-end">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($flashSales as $fs)
                            @php
                                $prod = $fs->product;
                                $statusKey = $fs->status();
                                $now = now();
                            @endphp
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @php
                                            $imgUrl = $prod ? ($prod->primaryImageUrl() ?? \App\Models\Product::publicImageUrl($prod->images->first()?->path)) : null;
                                        @endphp
                                        <div class="flex-shrink-0" style="width: 44px; height: 44px;">
                                            @if($imgUrl)
                                                <img src="{{ $imgUrl }}" alt="{{ $prod->name ?? '' }}" class="rounded border object-fit-cover w-100 h-100">
                                            @else
                                                <div class="w-100 h-100 rounded bg-light border d-flex align-items-center justify-content-center text-muted">
                                                    <i class="bi bi-image"></i>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            @if($prod)
                                                <a href="{{ route('product.show', $prod) }}" target="_blank" class="fw-semibold text-dark text-decoration-none d-block text-truncate" style="max-width: 260px;" title="{{ $prod->name }}">
                                                    {{ $prod->name }}
                                                </a>
                                                <span class="text-muted small">SKU: {{ $prod->sku ?: 'N/A' }}</span>
                                            @else
                                                <span class="text-danger small">{{ __('Product removed') }} (ID: {{ $fs->product_id }})</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="text-muted">₹{{ number_format((float) ($prod->base_price ?? 0), 2) }}</span>
                                </td>
                                <td>
                                    @if($fs->discount_percent > 0)
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle fw-bold fs-6">
                                            {{ (float) $fs->discount_percent }}% OFF
                                        </span>
                                    @else
                                        <span class="badge bg-secondary">Fixed</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="fw-bold text-success fs-6">
                                        ₹{{ number_format((float) ($fs->sale_price ?? ($prod ? $prod->effectivePrice() : 0)), 2) }}
                                    </span>
                                </td>
                                <td>
                                    <div class="small">
                                        <span class="text-muted">{{ __('From:') }}</span> <strong>{{ $fs->starts_at ? $fs->starts_at->format('d M Y, h:i A') : 'N/A' }}</strong>
                                    </div>
                                    <div class="small">
                                        <span class="text-muted">{{ __('To:') }}</span> <strong>{{ $fs->ends_at ? $fs->ends_at->format('d M Y, h:i A') : 'N/A' }}</strong>
                                    </div>
                                    @if($statusKey === 'active' && $fs->ends_at)
                                        <div class="small text-danger fw-semibold mt-1">
                                            <i class="bi bi-hourglass-split"></i> {{ __('Ends :time', ['time' => $fs->ends_at->diffForHumans()]) }}
                                        </div>
                                    @elseif($statusKey === 'upcoming' && $fs->starts_at)
                                        <div class="small text-primary fw-semibold mt-1">
                                            <i class="bi bi-calendar-event"></i> {{ __('Starts :time', ['time' => $fs->starts_at->diffForHumans()]) }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if($statusKey === 'active')
                                        <span class="admin-chip admin-chip--success d-inline-flex align-items-center gap-1">
                                            <span class="spinner-grow spinner-grow-sm text-success" style="width: 0.5rem; height: 0.5rem;" role="status"></span>
                                            {{ __('Live / Active') }}
                                        </span>
                                    @elseif($statusKey === 'upcoming')
                                        <span class="admin-chip admin-chip--info">
                                            {{ __('Upcoming') }}
                                        </span>
                                    @elseif($statusKey === 'expired')
                                        <span class="admin-chip admin-chip--muted">
                                            {{ __('Expired') }}
                                        </span>
                                    @else
                                        <span class="admin-chip admin-chip--warning">
                                            {{ __('Inactive') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <form method="post" action="{{ route('admin.flash-sales.toggle', $fs) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm p-0 border-0 bg-transparent text-secondary" title="{{ $fs->is_active ? __('Click to deactivate') : __('Click to activate') }}">
                                            @if($fs->is_active)
                                                <i class="bi bi-toggle-on text-success fs-4"></i>
                                            @else
                                                <i class="bi bi-toggle-off text-muted fs-4"></i>
                                            @endif
                                        </button>
                                    </form>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editFlashSale{{ $fs->id }}" title="{{ __('Edit flash sale') }}">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteFlashSale{{ $fs->id }}" title="{{ __('Delete flash sale') }}">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    {{ __('No flash sales configured yet.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="admin-pagination-wrap">{{ $flashSales->links() }}</div>

    {{-- Create Flash Sale Modal --}}
    <div class="modal fade flash-sale-modal" id="createFlashSaleModal" tabindex="-1" aria-labelledby="createFlashSaleModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title d-flex align-items-center gap-2" id="createFlashSaleModalTitle">
                        <i class="bi bi-lightning-charge-fill text-warning"></i>
                        {{ __('Create Flash Sale') }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <form method="post" action="{{ route('admin.flash-sales.store') }}" id="createFlashSaleForm" class="modal-body">
                    @csrf

                    @if(isset($errors) && $errors->any())
                        <div class="alert alert-danger py-2 mb-3">
                            <ul class="mb-0 small ps-3">
                                @foreach($errors->all() as $msg)
                                    <li>{{ $msg }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Products Selection --}}
                    <div class="mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label class="form-label fw-bold mb-0">{{ __('Select Products') }} <span class="text-danger">*</span></label>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="selectAllProducts">{{ __('Select All') }}</button>
                                <span class="text-muted">|</span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-secondary" id="deselectAllProducts">{{ __('Deselect All') }}</button>
                            </div>
                        </div>
                        <input type="text" id="productSearchFilter" class="form-control form-control-sm mb-2" placeholder="{{ __('Type to filter products…') }}">
                        <div class="product-select-scroll" id="productSelectList">
                            @foreach($products as $p)
                                <div class="form-check py-1 border-bottom border-light product-check-item">
                                    <input class="form-check-input product-check-input" type="checkbox" name="product_ids[]" value="{{ $p->id }}" id="prod_{{ $p->id }}">
                                    <label class="form-check-label d-flex justify-content-between w-100" for="prod_{{ $p->id }}">
                                        <span class="product-name-text">{{ $p->name }}</span>
                                        <span class="text-muted small">₹{{ number_format((float) $p->base_price, 2) }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        <div class="form-text small">{{ __('You can select one or multiple products to put on sale together.') }}</div>
                    </div>

                    {{-- Discount Percentage --}}
                    <div class="mb-3">
                        <label for="createDiscountPercent" class="form-label fw-bold">{{ __('Discount Percentage (%)') }} <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" name="discount_percent" id="createDiscountPercent" class="form-control" min="1" max="99" step="0.5" placeholder="e.g. 15" value="{{ old('discount_percent', 15) }}" required>
                            <span class="input-group-text fw-bold bg-light">% OFF</span>
                        </div>
                        <div class="form-text small">{{ __('Enter discount percentage from 1% to 99%. All product variants will be discounted by this percentage.') }}</div>
                    </div>

                    {{-- Start and End Schedule --}}
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="createStartsAt" class="form-label fw-bold">{{ __('Sale Starts At') }} <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="starts_at" id="createStartsAt" class="form-control" value="{{ old('starts_at', now()->format('Y-m-d\TH:i')) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label for="createEndsAt" class="form-label fw-bold">{{ __('Sale Ends At') }} <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="ends_at" id="createEndsAt" class="form-control" value="{{ old('ends_at', now()->addDays(2)->format('Y-m-d\TH:i')) }}" required>
                        </div>
                    </div>

                    {{-- Active Toggle --}}
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="is_active" id="createIsActive" value="1" checked>
                        <label class="form-check-label" for="createIsActive">{{ __('Active immediately (if current time is within start/end range)') }}</label>
                    </div>
                </form>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1" form="createFlashSaleForm">
                        <i class="bi bi-lightning-charge-fill"></i>
                        <span>{{ __('Create Flash Sale') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Edit & Delete Modals for Each Flash Sale --}}
    @foreach($flashSales as $fs)
        {{-- Edit Modal --}}
        <div class="modal fade flash-sale-modal" id="editFlashSale{{ $fs->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-md">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title d-flex align-items-center gap-2">
                            <i class="bi bi-pencil-square text-primary"></i>
                            {{ __('Edit Flash Sale') }}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <form method="post" action="{{ route('admin.flash-sales.update', $fs) }}" id="editFlashSaleForm{{ $fs->id }}" class="modal-body">
                        @csrf
                        @method('PATCH')

                        <div class="mb-3">
                            <label class="form-label text-muted small mb-1">{{ __('Product') }}</label>
                            <div class="fw-bold fs-6">{{ $fs->product->name ?? __('Unknown Product') }}</div>
                            <div class="text-muted small">Original Base Price: ₹{{ number_format((float) ($fs->product->base_price ?? 0), 2) }}</div>
                        </div>

                        <div class="mb-3">
                            <label for="editDiscountPercent{{ $fs->id }}" class="form-label fw-bold">{{ __('Discount Percentage (%)') }} <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" name="discount_percent" id="editDiscountPercent{{ $fs->id }}" class="form-control" min="1" max="99" step="0.5" value="{{ old('discount_percent', (float) $fs->discount_percent) }}" required>
                                <span class="input-group-text fw-bold bg-light">% OFF</span>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12">
                                <label for="editStartsAt{{ $fs->id }}" class="form-label fw-bold">{{ __('Starts At') }}</label>
                                <input type="datetime-local" name="starts_at" id="editStartsAt{{ $fs->id }}" class="form-control" value="{{ $fs->starts_at ? $fs->starts_at->format('Y-m-d\TH:i') : '' }}" required>
                            </div>
                            <div class="col-12">
                                <label for="editEndsAt{{ $fs->id }}" class="form-label fw-bold">{{ __('Ends At') }}</label>
                                <input type="datetime-local" name="ends_at" id="editEndsAt{{ $fs->id }}" class="form-control" value="{{ $fs->ends_at ? $fs->ends_at->format('Y-m-d\TH:i') : '' }}" required>
                            </div>
                        </div>

                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" name="is_active" id="editIsActive{{ $fs->id }}" value="1" @checked($fs->is_active)>
                            <label class="form-check-label" for="editIsActive{{ $fs->id }}">{{ __('Active') }}</label>
                        </div>
                    </form>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-primary" form="editFlashSaleForm{{ $fs->id }}">{{ __('Save changes') }}</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Delete Confirmation Modal --}}
        <div class="modal fade" id="deleteFlashSale{{ $fs->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-sm">
                <div class="modal-content">
                    <div class="modal-header">
                        <h6 class="modal-title fw-bold text-danger">{{ __('Delete Flash Sale') }}</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small mb-0">
                            {{ __('Are you sure you want to remove the flash sale for ":name"? Regular prices will be restored immediately.', ['name' => $fs->product->name ?? 'this product']) }}
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <form method="post" action="{{ route('admin.flash-sales.destroy', $fs) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-danger">{{ __('Delete') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Product list search filter in Create Flash Sale Modal
        var filterInput = document.getElementById('productSearchFilter');
        var selectList = document.getElementById('productSelectList');
        if (filterInput && selectList) {
            filterInput.addEventListener('input', function () {
                var term = this.value.toLowerCase().trim();
                var items = selectList.querySelectorAll('.product-check-item');
                items.forEach(function (item) {
                    var text = item.querySelector('.product-name-text').textContent.toLowerCase();
                    item.style.display = (term === '' || text.indexOf(term) !== -1) ? '' : 'none';
                });
            });
        }

        // Select All / Deselect All
        var selectAllBtn = document.getElementById('selectAllProducts');
        var deselectAllBtn = document.getElementById('deselectAllProducts');
        if (selectAllBtn && selectList) {
            selectAllBtn.addEventListener('click', function () {
                var checkboxes = selectList.querySelectorAll('.product-check-input');
                checkboxes.forEach(function (cb) {
                    if (cb.closest('.product-check-item').style.display !== 'none') {
                        cb.checked = true;
                    }
                });
            });
        }
        if (deselectAllBtn && selectList) {
            deselectAllBtn.addEventListener('click', function () {
                var checkboxes = selectList.querySelectorAll('.product-check-input');
                checkboxes.forEach(function (cb) {
                    cb.checked = false;
                });
            });
        }
    });
</script>
@endpush
