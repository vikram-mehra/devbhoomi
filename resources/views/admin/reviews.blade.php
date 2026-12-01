@extends('layouts.admin')

@section('title', __('Product Reviews'))

@section('page_subtitle')
    {{ __('Approve customer reviews before they appear on product pages, or hide/delete unwanted reviews.') }}
@endsection

@section('content')
    {{-- Status Tabs + Search Filters --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <ul class="nav nav-pills gap-2">
            <li class="nav-item">
                <a class="nav-link py-1 px-3 {{ $status === 'all' ? 'active' : 'bg-white border text-dark' }}"
                   href="{{ route('admin.reviews.index', array_filter(['q' => $search, 'rating' => $rating])) }}">
                    {{ __('All') }}
                    <span class="badge rounded-pill ms-1 {{ $status === 'all' ? 'bg-white text-primary' : 'bg-light text-dark border' }}">{{ $counts['all'] }}</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link py-1 px-3 {{ $status === 'pending' ? 'active' : 'bg-white border text-dark' }}"
                   href="{{ route('admin.reviews.index', array_filter(['status' => 'pending', 'q' => $search, 'rating' => $rating])) }}">
                    {{ __('Pending Approval') }}
                    <span class="badge rounded-pill ms-1 {{ $counts['pending'] > 0 ? 'bg-warning text-dark' : ($status === 'pending' ? 'bg-white text-primary' : 'bg-light text-dark border') }}">{{ $counts['pending'] }}</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link py-1 px-3 {{ $status === 'approved' ? 'active' : 'bg-white border text-dark' }}"
                   href="{{ route('admin.reviews.index', array_filter(['status' => 'approved', 'q' => $search, 'rating' => $rating])) }}">
                    {{ __('Approved') }}
                    <span class="badge rounded-pill ms-1 {{ $status === 'approved' ? 'bg-white text-primary' : 'bg-success-subtle text-success border border-success-subtle' }}">{{ $counts['approved'] }}</span>
                </a>
            </li>
        </ul>

        <form method="get" action="{{ route('admin.reviews.index') }}" class="d-flex flex-wrap gap-2 align-items-center">
            @if($status !== 'all')
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <select name="rating" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                <option value="">{{ __('All Ratings') }}</option>
                @for($s = 5; $s >= 1; $s--)
                    <option value="{{ $s }}" @selected((string) $rating === (string) $s)>{{ $s }} ★</option>
                @endfor
            </select>
            <div class="input-group input-group-sm" style="width: 240px;">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="{{ __('Search product, customer…') }}">
                <button class="btn btn-outline-primary btn-sm">{{ __('Filter') }}</button>
            </div>
            @if($search !== '' || ($rating !== null && $rating !== ''))
                <a href="{{ route('admin.reviews.index', $status !== 'all' ? ['status' => $status] : []) }}" class="btn btn-sm btn-outline-secondary">{{ __('Reset') }}</a>
            @endif
        </form>
    </div>

    <div class="card border-0 shadow-sm admin-data-card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <span class="admin-data-card__title d-block">{{ __('Customer Reviews') }}</span>
                <span class="admin-data-card__meta">
                    {{ __('Pending reviews are shown at the top. Only approved reviews are visible on the website and counted in product ratings.') }}
                </span>
            </div>
            @if($counts['pending'] > 0)
                <form method="post" action="{{ route('admin.reviews.bulk-approve') }}" id="bulkApproveForm" class="d-inline-flex align-items-center gap-2">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold" id="bulkApproveBtn" disabled>
                        <i class="bi bi-check2-all me-1"></i>{{ __('Approve Selected') }} (<span id="selectedReviewCount">0</span>)
                    </button>
                </form>
            @endif
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 admin-table">
                    <thead>
                        <tr>
                            @if($counts['pending'] > 0)
                                <th style="width: 2.25rem;" class="ps-3">
                                    <input type="checkbox" class="form-check-input" id="selectAllPending" title="{{ __('Select all pending on this page') }}">
                                </th>
                            @endif
                            <th>{{ __('Product') }}</th>
                            <th>{{ __('Customer') }}</th>
                            <th>{{ __('Rating') }}</th>
                            <th style="min-width: 260px;">{{ __('Review') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Date') }}</th>
                            <th class="text-end">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($reviews as $rev)
                            <tr class="{{ ! $rev->is_approved ? 'table-warning bg-opacity-25' : '' }}">
                                @if($counts['pending'] > 0)
                                    <td class="ps-3">
                                        @if(! $rev->is_approved)
                                            <input type="checkbox" name="review_ids[]" value="{{ $rev->id }}" form="bulkApproveForm" class="form-check-input js-pending-review-cb">
                                        @endif
                                    </td>
                                @endif
                                <td>
                                    @if($rev->product)
                                        <div class="d-flex align-items-center gap-2">
                                            @php
                                                $thumb = $rev->product->primaryImageUrl();
                                            @endphp
                                            @if($thumb)
                                                <img src="{{ \App\Support\OptimizedImage::url($thumb, 120) }}" alt="" width="38" height="38" class="rounded border object-fit-cover flex-shrink-0">
                                            @endif
                                            <div>
                                                <a href="{{ route('product.show', $rev->product) }}" target="_blank" rel="noopener" class="fw-semibold text-decoration-none text-dark d-block" style="max-width: 190px;">
                                                    {{ \Illuminate\Support\Str::limit($rev->product->name, 42) }}
                                                </a>
                                                <span class="small text-muted">ID #{{ $rev->product->id }}</span>
                                            </div>
                                        </div>
                                    @else
                                        <span class="text-muted small">{{ __('Deleted product') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold small">{{ $rev->user->name ?? __('Unknown') }}</div>
                                    <div class="small text-muted text-break" style="max-width: 180px;">{{ $rev->user->email ?? '—' }}</div>
                                </td>
                                <td class="text-nowrap">
                                    <span class="badge text-white fw-bold d-inline-flex align-items-center gap-1" style="background: {{ $rev->rating >= 4 ? '#15803d' : ($rev->rating == 3 ? '#ca8a04' : '#dc2626') }};">
                                        {{ $rev->rating }} <i class="bi bi-star-fill" style="font-size: 0.7rem;"></i>
                                    </span>
                                </td>
                                <td>
                                    @if(filled($rev->title))
                                        <div class="fw-semibold small text-dark mb-1">{{ $rev->title }}</div>
                                    @endif
                                    @if(filled($rev->body))
                                        <div class="small text-secondary" style="max-width: 340px; white-space: normal; line-height: 1.45;">{{ $rev->body }}</div>
                                    @else
                                        <span class="small text-muted fst-italic">{{ __('No comment text') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($rev->is_approved)
                                        <span class="admin-chip admin-chip--success">{{ __('Approved') }}</span>
                                    @else
                                        <span class="admin-chip admin-chip--warning">{{ __('Pending') }}</span>
                                    @endif
                                </td>
                                <td class="small text-muted text-nowrap">
                                    {{ optional($rev->created_at)->format('d M Y') }}
                                    <div style="font-size: 0.72rem;">{{ optional($rev->created_at)->format('h:i A') }}</div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex gap-1 align-items-center">
                                        @if(! $rev->is_approved)
                                            <form method="post" action="{{ route('admin.reviews.approve', $rev) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1" title="{{ __('Approve & publish review') }}">
                                                    <i class="bi bi-check-lg"></i> {{ __('Approve') }}
                                                </button>
                                            </form>
                                        @else
                                            <form method="post" action="{{ route('admin.reviews.unapprove', $rev) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-warning d-inline-flex align-items-center gap-1" title="{{ __('Hide from website') }}">
                                                    <i class="bi bi-eye-slash"></i> {{ __('Hide') }}
                                                </button>
                                            </form>
                                        @endif

                                        <form method="post" action="{{ route('admin.reviews.destroy', $rev) }}" class="d-inline" onsubmit="return confirm(@json(__('Permanently delete this review?')));">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('Delete review') }}">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $counts['pending'] > 0 ? 8 : 7 }}" class="text-center py-5 text-muted">
                                    <i class="bi bi-chat-square-text fs-2 d-block mb-2 opacity-50"></i>
                                    {{ __('No product reviews found matching your filters.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="admin-pagination-wrap">{{ $reviews->links() }}</div>

    @push('scripts')
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var selectAll = document.getElementById('selectAllPending');
        var boxes = Array.from(document.querySelectorAll('.js-pending-review-cb'));
        var btn = document.getElementById('bulkApproveBtn');
        var countEl = document.getElementById('selectedReviewCount');

        function sync() {
            var checked = boxes.filter(function (b) { return b.checked; }).length;
            if (countEl) countEl.textContent = checked;
            if (btn) btn.disabled = checked === 0;
            if (selectAll) {
                selectAll.checked = boxes.length > 0 && checked === boxes.length;
                selectAll.indeterminate = checked > 0 && checked < boxes.length;
            }
        }

        if (selectAll) {
            selectAll.addEventListener('change', function () {
                boxes.forEach(function (b) { b.checked = selectAll.checked; });
                sync();
            });
        }
        boxes.forEach(function (b) { b.addEventListener('change', sync); });
        sync();
    });
    </script>
    @endpush
@endsection
