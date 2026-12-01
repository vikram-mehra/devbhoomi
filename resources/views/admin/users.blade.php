@extends('layouts.admin')

@php
    $isCustomer = ($type ?? 'customer') === 'customer';
    $pageTitle = $isCustomer ? __('Customers') : __('Admin & Staff');
    $allModules = $allModules ?? \App\Support\AdminMenuAccess::allModules();
    $totalModules = $totalModules ?? count($allModules);
@endphp

@section('title', $pageTitle)

@section('content')

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <form method="get" action="{{ $isCustomer ? route('admin.users.customers') : route('admin.users.admins') }}" class="d-flex gap-2 align-items-center" style="max-width: 360px; flex: 1 1 240px;">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="{{ $isCustomer ? __('Search customers…') : __('Search admin/staff…') }}">
                <button class="btn btn-outline-primary btn-sm">{{ __('Search') }}</button>
            </div>
            @if(request()->filled('q'))
                <a href="{{ $isCustomer ? route('admin.users.customers') : route('admin.users.admins') }}" class="btn btn-sm btn-outline-secondary text-nowrap">{{ __('Reset') }}</a>
            @endif
        </form>

        @if(! $isCustomer)
            <a href="{{ route('admin.users.create') }}" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold d-inline-flex align-items-center gap-1 shadow-sm">
                <i class="bi bi-person-plus-fill"></i>
                {{ __('Add Internal User') }}
            </a>
        @endif
    </div>

    <div class="card border-0 shadow-sm admin-data-card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <span class="admin-data-card__title d-block">{{ $pageTitle }}</span>
                <span class="admin-data-card__meta">
                    @if($isCustomer)
                        {{ __('Total registered customer accounts.') }}
                    @else
                        {{ __('Manage internal users (Admin, SEO, Internal User) and assign menu/page access.') }}
                    @endif
                </span>
            </div>
            <span class="badge rounded-pill px-3 py-2 fw-semibold border" style="background: var(--admin-teal-soft); color: var(--admin-teal-hover); border-color: rgba(13, 148, 136, 0.25) !important;">{{ $users->total() }}</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('Email') }}</th>
                            <th>{{ __('Status') }}</th>
                            @if($isCustomer)
                                <th>{{ __('Orders') }}</th>
                                <th>{{ __('Joined') }}</th>
                            @else
                                <th>{{ __('Role') }}</th>
                                <th>{{ __('Menu / Page Access') }}</th>
                            @endif
                            <th class="text-end">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $u)
                            @php
                                $perms = $u->isInternalUser() ? $u->effectiveAdminPermissions() : [];
                                $permCount = count($perms);
                                $isFullAccess = $u->isInternalUser() && $permCount >= $totalModules;
                            @endphp
                            <tr>
                                <td class="fw-semibold">
                                    {{ $u->name }}
                                    @if($u->id === auth()->id())
                                        <span class="badge bg-light text-secondary border ms-1 fw-normal">{{ __('You') }}</span>
                                    @endif
                                </td>
                                <td class="small text-break">{{ $u->email }}</td>
                                <td>
                                    @if($isCustomer)
                                        @if($u->hasVerifiedEmail())
                                            <span class="admin-chip admin-chip--success">{{ __('Verified') }}</span>
                                        @else
                                            <span class="admin-chip admin-chip--warning">{{ __('Unverified') }}</span>
                                        @endif
                                    @else
                                        @if($u->account_status === \App\Models\User::ACCOUNT_INACTIVE)
                                            <span class="admin-chip admin-chip--danger">{{ __('Inactive') }}</span>
                                        @else
                                            <span class="admin-chip admin-chip--success">{{ __('Active') }}</span>
                                        @endif
                                    @endif
                                </td>
                                @if($isCustomer)
                                    <td>
                                        <span class="badge rounded-pill bg-light text-dark border px-2 py-1">
                                            {{ $u->orders_count ?? 0 }} {{ __('orders') }}
                                        </span>
                                    </td>
                                    <td class="small text-muted">
                                        {{ optional($u->created_at)->format('d M Y') }}
                                    </td>
                                @else
                                    <td>
                                        @if($u->role === 'admin')
                                            <span class="admin-chip admin-chip--danger">{{ __('Admin') }}</span>
                                        @elseif($u->role === 'seo')
                                            <span class="admin-chip admin-chip--success">{{ __('SEO') }}</span>
                                        @elseif($u->role === 'staff')
                                            <span class="admin-chip admin-chip--info" style="background: rgba(14, 165, 233, 0.14); color: #0369a1;">{{ __('Internal User') }}</span>
                                        @elseif($u->role === 'vendor')
                                            <span class="admin-chip admin-chip--warning">{{ __('Vendor') }}</span>
                                        @else
                                            <span class="admin-chip admin-chip--muted">{{ $u->role }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(! $u->isInternalUser())
                                            <span class="text-muted small">{{ __('No admin access') }}</span>
                                        @elseif($isFullAccess)
                                            <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                                <i class="bi bi-check-all me-1"></i>{{ __('Full Access') }} ({{ $totalModules }}/{{ $totalModules }})
                                            </span>
                                        @elseif($permCount === 0)
                                            <span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                                                {{ __('No pages assigned') }}
                                            </span>
                                        @else
                                            <div class="d-flex flex-wrap align-items-center gap-1" style="max-width: 280px;">
                                                <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                                                    {{ $permCount }} / {{ $totalModules }} {{ __('pages') }}
                                                </span>
                                                @foreach(array_slice($perms, 0, 3) as $pk)
                                                    @if(isset($allModules[$pk]))
                                                        <span class="badge bg-light text-dark border fw-normal" style="font-size: 0.7rem;">{{ $allModules[$pk]['label'] }}</span>
                                                    @endif
                                                @endforeach
                                                @if($permCount > 3)
                                                    <span class="small text-muted">+{{ $permCount - 3 }} {{ __('more') }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                @endif
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap gap-2 justify-content-end align-items-center">
                                        @if($isCustomer)
                                            <a href="{{ route('admin.users.show', $u) }}"
                                                class="btn btn-sm btn-outline-info d-inline-flex align-items-center gap-1"
                                                title="{{ __('View customer details and address') }}">
                                                <i class="bi bi-person-lines-fill"></i>
                                            </a>
                                            <a href="{{ route('admin.orders.index', ['user_id' => $u->id]) }}"
                                                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                                title="{{ __('View orders for this customer') }}">
                                                <i class="bi bi-bag-check"></i>
                                                <span class="badge bg-primary text-white ms-1">{{ $u->orders_count ?? 0 }}</span>
                                            </a>
                                        @else
                                            @if($u->isInternalUser())
                                                <a href="{{ route('admin.users.edit', $u) }}"
                                                    class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                                    title="{{ __('Edit user and menu/page access') }}">
                                                    <i class="bi bi-sliders"></i>
                                                    <span>{{ __('Edit / Access') }}</span>
                                                </a>
                                            @endif

                                            <form method="post" action="{{ route('admin.users.role', $u) }}" class="d-inline-flex gap-1 align-items-center">
                                                @csrf
                                                <select name="role" class="form-select form-select-sm" style="width: auto; min-width: 7.5rem;" @if($u->id === auth()->id()) disabled @endif>
                                                    <option value="admin" @selected($u->role === 'admin')>{{ __('Admin') }}</option>
                                                    <option value="seo" @selected($u->role === 'seo')>{{ __('SEO') }}</option>
                                                    <option value="staff" @selected($u->role === 'staff')>{{ __('Internal User') }}</option>
                                                    <option value="vendor" @selected($u->role === 'vendor')>{{ __('Vendor') }}</option>
                                                    <option value="user" @selected($u->role === 'user')>{{ __('Customer') }}</option>
                                                </select>
                                                <button type="submit" class="btn btn-sm btn-outline-secondary" @if($u->id === auth()->id()) disabled @endif>{{ __('Save') }}</button>
                                            </form>

                                            @if($u->id !== auth()->id())
                                                <button type="button"
                                                    class="btn btn-sm btn-outline-danger"
                                                    title="{{ __('Delete user') }}"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#deleteUserModal"
                                                    data-action="{{ route('admin.users.destroy', $u) }}"
                                                    data-name="{{ $u->name }}"
                                                    data-email="{{ $u->email }}">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            @else
                                                <button type="button" class="btn btn-sm btn-outline-secondary opacity-50" disabled title="{{ __('Cannot delete yourself') }}">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    {{ $isCustomer ? __('No customer accounts found.') : __('No admin or staff accounts found.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="admin-pagination-wrap">{{ $users->links() }}</div>

    {{-- Delete User Confirmation Modal --}}
    <div class="modal fade" id="deleteUserModal" tabindex="-1" aria-labelledby="deleteUserModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
                <div class="modal-header bg-light border-0 py-3">
                    <h5 class="modal-title fw-bold text-danger d-flex align-items-center gap-2 mb-0" id="deleteUserModalLabel">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        {{ __('Confirm User Deletion') }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="mb-2">{{ __('Are you sure you want to delete this user?') }}</p>
                    <div class="alert alert-danger py-2 px-3 small mb-3">
                        <strong id="deleteUserName"></strong> (<span id="deleteUserEmail"></span>)
                    </div>
                    <div class="p-3 bg-light rounded small text-danger border border-danger-subtle mb-0">
                        <i class="bi bi-exclamation-octagon me-1"></i>
                        <strong>{{ __('Warning') }}:</strong> {{ __('This will permanently delete this user and all related records including their orders, order items, addresses, reviews, cart, and profile. This action cannot be undone.') }}
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 py-3">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <form id="deleteUserForm" method="post" action="">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger d-inline-flex align-items-center gap-2">
                            <i class="bi bi-trash"></i>
                            {{ __('Yes, Delete Everything') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var deleteModal = document.getElementById('deleteUserModal');
        if (!deleteModal) return;

        deleteModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            var action = button.getAttribute('data-action');
            var name = button.getAttribute('data-name');
            var email = button.getAttribute('data-email');

            document.getElementById('deleteUserForm').action = action;
            document.getElementById('deleteUserName').textContent = name;
            document.getElementById('deleteUserEmail').textContent = email;
        });
    });
    </script>
    @endpush
@endsection
