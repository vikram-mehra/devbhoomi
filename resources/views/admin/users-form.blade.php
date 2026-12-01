@extends('layouts.admin')

@php
    $isEdit = isset($user) && $user !== null;
    $pageTitle = $isEdit ? __('Edit Internal User & Access') : __('Add Internal User');
    $currentRole = old('role', $isEdit ? $user->role : \App\Models\User::ROLE_STAFF);
    $currentStatus = old('account_status', $isEdit ? ($user->account_status ?: \App\Models\User::ACCOUNT_ACTIVE) : \App\Models\User::ACCOUNT_ACTIVE);
    $selectedSet = array_flip(is_array($selectedPermissions) ? $selectedPermissions : []);
    $totalModulesCount = count(\App\Support\AdminMenuAccess::allKeys());
@endphp

@section('title', $pageTitle)

@section('page_subtitle')
    {{ $isEdit ? __('Update internal user details, role, and assigned admin menus/pages.') : __('Create an internal account (Admin, SEO, or Internal User) and assign exact menu/page permissions.') }}
@endsection

@section('breadcrumbs')
    <nav class="admin-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ auth()->user()->adminHomeUrl() }}">{{ __('Home') }}</a>
        <span class="admin-breadcrumb__sep" aria-hidden="true">/</span>
        <a href="{{ route('admin.users.admins') }}">{{ __('Admin & Staff') }}</a>
        <span class="admin-breadcrumb__sep" aria-hidden="true">/</span>
        <span>{{ $isEdit ? __('Edit') : __('Add User') }}</span>
    </nav>
@endsection

@section('content')
    @if($errors->any())
        <div class="alert alert-danger shadow-sm border-0 mb-4">
            <div class="fw-semibold mb-1"><i class="bi bi-exclamation-circle me-1"></i>{{ __('Please fix the following errors:') }}</div>
            <ul class="mb-0 small">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="post" action="{{ $isEdit ? route('admin.users.update', $user) : route('admin.users.store') }}" id="internalUserForm">
        @csrf
        @if($isEdit)
            @method('PATCH')
        @endif

        <div class="row g-4">
            {{-- Left Column: Account Details --}}
            <div class="col-12 col-xl-4">
                <div class="card border-0 shadow-sm admin-data-card h-100">
                    <div class="card-header">
                        <span class="admin-data-card__title d-block">{{ __('Account Details') }}</span>
                        <span class="admin-data-card__meta">{{ __('Login credentials and internal role.') }}</span>
                    </div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <label for="userName" class="form-label fw-semibold small">{{ __('Full Name') }} <span class="text-danger">*</span></label>
                            <input type="text" id="userName" name="name" value="{{ old('name', $user->name ?? '') }}" class="form-control @error('name') is-invalid @enderror" required maxlength="120" placeholder="{{ __('e.g. Rahul Sharma') }}">
                        </div>

                        <div class="mb-3">
                            <label for="userEmail" class="form-label fw-semibold small">{{ __('Email Address') }} <span class="text-danger">*</span></label>
                            <input type="email" id="userEmail" name="email" value="{{ old('email', $user->email ?? '') }}" class="form-control @error('email') is-invalid @enderror" required maxlength="255" placeholder="{{ __('e.g. rahul@devbhoominaturals.com') }}">
                            <div class="form-text small">{{ __('Used to sign in at') }} <code>/admin/login</code></div>
                        </div>

                        <div class="mb-3">
                            <label for="userPhone" class="form-label fw-semibold small">{{ __('Phone (optional)') }}</label>
                            <input type="text" id="userPhone" name="phone" value="{{ old('phone', $user->phone ?? '') }}" class="form-control @error('phone') is-invalid @enderror" maxlength="24" placeholder="{{ __('e.g. 9876543210') }}">
                        </div>

                        <div class="mb-3">
                            <label for="userRole" class="form-label fw-semibold small">{{ __('Role') }} <span class="text-danger">*</span></label>
                            <select id="userRole" name="role" class="form-select @error('role') is-invalid @enderror" required>
                                @foreach($roles as $roleKey => $roleInfo)
                                    <option value="{{ $roleKey }}" data-description="{{ __($roleInfo['description']) }}" @selected($currentRole === $roleKey)>
                                        {{ __($roleInfo['label']) }}
                                    </option>
                                @endforeach
                            </select>
                            <div id="roleDescriptionText" class="form-text small mt-1">
                                {{ __($roles[$currentRole]['description'] ?? '') }}
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="userStatus" class="form-label fw-semibold small">{{ __('Account Status') }} <span class="text-danger">*</span></label>
                            <select id="userStatus" name="account_status" class="form-select @error('account_status') is-invalid @enderror" required>
                                <option value="active" @selected($currentStatus === 'active')>{{ __('Active (Can sign in)') }}</option>
                                <option value="inactive" @selected($currentStatus === 'inactive') @if($isEdit && $user->id === auth()->id()) disabled @endif>{{ __('Inactive (Blocked from admin)') }}</option>
                            </select>
                        </div>

                        <hr class="my-3">

                        <div class="mb-3">
                            <label for="userPassword" class="form-label fw-semibold small">
                                {{ $isEdit ? __('New Password (leave blank to keep current)') : __('Password') }}
                                @if(! $isEdit)<span class="text-danger">*</span>@endif
                            </label>
                            <input type="password" id="userPassword" name="password" class="form-control @error('password') is-invalid @enderror" {{ $isEdit ? '' : 'required' }} minlength="8" autocomplete="new-password" placeholder="{{ __('Minimum 8 characters') }}">
                        </div>

                        <div class="mb-0">
                            <label for="userPasswordConfirm" class="form-label fw-semibold small">
                                {{ __('Confirm Password') }}
                                @if(! $isEdit)<span class="text-danger">*</span>@endif
                            </label>
                            <input type="password" id="userPasswordConfirm" name="password_confirmation" class="form-control" {{ $isEdit ? '' : 'required' }} minlength="8" autocomplete="new-password" placeholder="{{ __('Re-enter password') }}">
                        </div>
                    </div>
                </div>
            </div>

            {{-- Right Column: Menu & Page Access Matrix --}}
            <div class="col-12 col-xl-8">
                <div class="card border-0 shadow-sm admin-data-card">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <span class="admin-data-card__title d-block">{{ __('Menu & Page Access') }}</span>
                            <span class="admin-data-card__meta">{{ __('Select the exact sidebar menus and admin pages this user can view and manage.') }}</span>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span id="selectedCountBadge" class="badge rounded-pill px-3 py-2 fw-semibold border" style="background: var(--admin-teal-soft); color: var(--admin-teal-hover); border-color: rgba(13, 148, 136, 0.25) !important;">
                                <span id="selectedCountNum">{{ count($selectedSet) }}</span> / {{ $totalModulesCount }} {{ __('selected') }}
                            </span>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="btnApplyRoleDefault">
                                <i class="bi bi-magic me-1"></i>{{ __('Role Default') }}
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-success" id="btnSelectAllPerms">
                                {{ __('Select All') }}
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnClearAllPerms">
                                {{ __('Clear All') }}
                            </button>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-3">
                            @foreach($permissionGroups as $groupKey => $group)
                                <div class="col-12 col-md-6">
                                    <div class="border rounded-3 p-3 h-100 bg-body-tertiary bg-opacity-25 perm-group-card" data-group="{{ $groupKey }}">
                                        <div class="d-flex align-items-center justify-content-between border-bottom pb-2 mb-2">
                                            <div class="fw-semibold d-flex align-items-center gap-2">
                                                <i class="bi {{ $group['icon'] }} text-primary"></i>
                                                <span>{{ __($group['label']) }}</span>
                                            </div>
                                            <div class="form-check form-switch m-0">
                                                <input class="form-check-input js-group-toggle" type="checkbox" role="switch" id="group_toggle_{{ $groupKey }}" data-group="{{ $groupKey }}">
                                                <label class="form-check-label small text-muted" for="group_toggle_{{ $groupKey }}">{{ __('All') }}</label>
                                            </div>
                                        </div>

                                        <div class="d-flex flex-column gap-2">
                                            @foreach($group['items'] as $permKey => $perm)
                                                @php
                                                    $isChecked = isset($selectedSet[$permKey]);
                                                    $isLockedSelf = $isEdit && $user->id === auth()->id() && $permKey === 'users_admins';
                                                @endphp
                                                <label class="d-flex align-items-start gap-2 p-2 rounded-2 perm-item-row" style="cursor: pointer; transition: background 0.15s;">
                                                    <input
                                                        type="checkbox"
                                                        name="permissions[]"
                                                        value="{{ $permKey }}"
                                                        class="form-check-input mt-1 flex-shrink-0 js-perm-checkbox"
                                                        data-group="{{ $groupKey }}"
                                                        @checked($isChecked || $isLockedSelf)
                                                        @if($isLockedSelf) onclick="return false;" @endif
                                                    >
                                                    <span class="d-block lh-sm">
                                                        <span class="fw-medium small d-block">
                                                            {{ __($perm['label']) }}
                                                            @if($isLockedSelf)
                                                                <span class="badge bg-light text-secondary border ms-1" style="font-size: 0.65rem;">{{ __('Required') }}</span>
                                                            @endif
                                                        </span>
                                                        <span class="text-muted d-block" style="font-size: 0.74rem;">{{ __($perm['description']) }}</span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="card-footer bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2 py-3 px-4">
                        <a href="{{ route('admin.users.admins') }}" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>{{ __('Back to Admin & Staff') }}
                        </a>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>{{ $isEdit ? __('Save User & Permissions') : __('Create Internal User') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('styles')
<style>
    .perm-item-row:hover {
        background: rgba(13, 148, 136, 0.06);
    }
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var isEdit = @json($isEdit);
    var roleDefaults = @json($roleDefaults);
    var roleSelect = document.getElementById('userRole');
    var roleDesc = document.getElementById('roleDescriptionText');
    var checkboxes = Array.from(document.querySelectorAll('.js-perm-checkbox'));
    var groupToggles = Array.from(document.querySelectorAll('.js-group-toggle'));
    var countEl = document.getElementById('selectedCountNum');

    function syncGroupTogglesAndCount() {
        var totalChecked = 0;
        checkboxes.forEach(function (cb) {
            if (cb.checked) totalChecked++;
        });
        if (countEl) countEl.textContent = totalChecked;

        groupToggles.forEach(function (gt) {
            var g = gt.getAttribute('data-group');
            var groupCbs = checkboxes.filter(function (cb) { return cb.getAttribute('data-group') === g; });
            var checkedInGroup = groupCbs.filter(function (cb) { return cb.checked; }).length;
            gt.checked = groupCbs.length > 0 && checkedInGroup === groupCbs.length;
            gt.indeterminate = checkedInGroup > 0 && checkedInGroup < groupCbs.length;
        });
    }

    function applyPermissionsList(list) {
        var set = new Set(list || []);
        checkboxes.forEach(function (cb) {
            if (cb.getAttribute('onclick') === 'return false;') {
                cb.checked = true;
                return;
            }
            cb.checked = set.has(cb.value);
        });
        syncGroupTogglesAndCount();
    }

    function updateRoleDescription() {
        var opt = roleSelect.options[roleSelect.selectedIndex];
        if (opt && roleDesc) {
            roleDesc.textContent = opt.getAttribute('data-description') || '';
        }
    }

    // Auto-select Homepage FAQs when Full Platform Settings is checked
    var settingsCb = checkboxes.find(function (cb) { return cb.value === 'settings'; });
    var faqsCb = checkboxes.find(function (cb) { return cb.value === 'settings_faqs'; });
    if (settingsCb && faqsCb) {
        settingsCb.addEventListener('change', function () {
            if (settingsCb.checked) {
                faqsCb.checked = true;
            }
            syncGroupTogglesAndCount();
        });
    }

    checkboxes.forEach(function (cb) {
        cb.addEventListener('change', syncGroupTogglesAndCount);
    });

    groupToggles.forEach(function (gt) {
        gt.addEventListener('change', function () {
            var g = gt.getAttribute('data-group');
            checkboxes.forEach(function (cb) {
                if (cb.getAttribute('data-group') === g && cb.getAttribute('onclick') !== 'return false;') {
                    cb.checked = gt.checked;
                }
            });
            syncGroupTogglesAndCount();
        });
    });

    if (roleSelect) {
        roleSelect.addEventListener('change', function () {
            updateRoleDescription();
            // When creating a new user, automatically apply the role's default menu preset
            if (!isEdit && roleDefaults[roleSelect.value]) {
                applyPermissionsList(roleDefaults[roleSelect.value]);
            }
        });
    }

    var btnApplyDefault = document.getElementById('btnApplyRoleDefault');
    if (btnApplyDefault) {
        btnApplyDefault.addEventListener('click', function () {
            if (roleSelect && roleDefaults[roleSelect.value]) {
                applyPermissionsList(roleDefaults[roleSelect.value]);
            }
        });
    }

    var btnSelectAll = document.getElementById('btnSelectAllPerms');
    if (btnSelectAll) {
        btnSelectAll.addEventListener('click', function () {
            checkboxes.forEach(function (cb) { cb.checked = true; });
            syncGroupTogglesAndCount();
        });
    }

    var btnClearAll = document.getElementById('btnClearAllPerms');
    if (btnClearAll) {
        btnClearAll.addEventListener('click', function () {
            checkboxes.forEach(function (cb) {
                if (cb.getAttribute('onclick') !== 'return false;') {
                    cb.checked = false;
                }
            });
            syncGroupTogglesAndCount();
        });
    }

    updateRoleDescription();
    syncGroupTogglesAndCount();
});
</script>
@endpush
