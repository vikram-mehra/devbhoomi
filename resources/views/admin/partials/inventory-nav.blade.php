@php
    $navUser = auth()->user();
    $inventoryOpen = request()->routeIs('admin.inventory.dashboard', 'admin.inventory.product-inventory', 'admin.products.*', 'admin.variant-labels.*');
    $transactionsOpen = request()->routeIs('admin.purchases.*', 'admin.sales.*', 'admin.returns.*');
    $managementOpen = request()->routeIs('admin.suppliers.*', 'admin.warehouses.*');
    $reportsOpen = request()->routeIs('admin.reports.inventory', 'admin.inventory.ledger*', 'admin.reports.variant-sales');
@endphp

@if($navUser->canAccessAdminModule('inventory_dashboard'))
<div class="admin-nav-group {{ $inventoryOpen ? 'is-open' : '' }}" data-nav-group>
    <button type="button" class="admin-nav-group__toggle" aria-expanded="{{ $inventoryOpen ? 'true' : 'false' }}">
        <span class="admin-nav-group__title"><i class="bi bi-box-seam" aria-hidden="true"></i>{{ __('Inventory') }}</span>
        <i class="bi bi-chevron-down admin-nav-group__chevron" aria-hidden="true"></i>
    </button>
    <div class="admin-nav-group__panel">
        <a href="{{ route('admin.inventory.dashboard') }}" class="admin-sidebar__link {{ request()->routeIs('admin.inventory.dashboard') ? 'is-active' : '' }}">
            <i class="bi bi-speedometer2" aria-hidden="true"></i>{{ __('Dashboard') }}
        </a>
        @if($navUser->canAccessAdminModule('products'))
        <a href="{{ route('admin.products.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.products.*') ? 'is-active' : '' }}">
            <i class="bi bi-bag" aria-hidden="true"></i>{{ __('Products') }}
        </a>
        @endif
        @if($navUser->canAccessAdminModule('variant_labels'))
        <a href="{{ route('admin.variant-labels.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.variant-labels.*') ? 'is-active' : '' }}">
            <i class="bi bi-tags" aria-hidden="true"></i>{{ __('Variant labels & options') }}
        </a>
        @endif
        <a href="{{ route('admin.inventory.product-inventory') }}" class="admin-sidebar__link {{ request()->routeIs('admin.inventory.product-inventory') ? 'is-active' : '' }}">
            <i class="bi bi-boxes" aria-hidden="true"></i>{{ __('Product inventory / stock') }}
        </a>
    </div>
</div>
@endif

@if($navUser->canAccessAnyAdminModule(['purchases', 'sales', 'returns']))
<div class="admin-nav-group {{ $transactionsOpen ? 'is-open' : '' }}" data-nav-group>
    <button type="button" class="admin-nav-group__toggle" aria-expanded="{{ $transactionsOpen ? 'true' : 'false' }}">
        <span class="admin-nav-group__title"><i class="bi bi-cash-stack" aria-hidden="true"></i>{{ __('Transactions') }}</span>
        <i class="bi bi-chevron-down admin-nav-group__chevron" aria-hidden="true"></i>
    </button>
    <div class="admin-nav-group__panel">
        @if($navUser->canAccessAdminModule('purchases'))
        <a href="{{ route('admin.purchases.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.purchases.*') ? 'is-active' : '' }}">
            <i class="bi bi-cart-plus" aria-hidden="true"></i>{{ __('Purchases') }}
        </a>
        @endif
        @if($navUser->canAccessAdminModule('sales'))
        <a href="{{ route('admin.sales.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.sales.*') ? 'is-active' : '' }}">
            <i class="bi bi-receipt" aria-hidden="true"></i>{{ __('Sales') }}
        </a>
        @endif
        @if($navUser->canAccessAdminModule('returns'))
        <a href="{{ route('admin.returns.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.returns.*') ? 'is-active' : '' }}">
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>{{ __('Returns') }}
        </a>
        @endif
    </div>
</div>
@endif

@if($navUser->canAccessAnyAdminModule(['suppliers', 'warehouses']))
<div class="admin-nav-group {{ $managementOpen ? 'is-open' : '' }}" data-nav-group>
    <button type="button" class="admin-nav-group__toggle" aria-expanded="{{ $managementOpen ? 'true' : 'false' }}">
        <span class="admin-nav-group__title"><i class="bi bi-building" aria-hidden="true"></i>{{ __('Management') }}</span>
        <i class="bi bi-chevron-down admin-nav-group__chevron" aria-hidden="true"></i>
    </button>
    <div class="admin-nav-group__panel">
        @if($navUser->canAccessAdminModule('suppliers'))
        <a href="{{ route('admin.suppliers.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.suppliers.index', 'admin.suppliers.show') ? 'is-active' : '' }}">
            <i class="bi bi-truck" aria-hidden="true"></i>{{ __('Suppliers') }}
        </a>
        <a href="{{ route('admin.suppliers.items') }}" class="admin-sidebar__link {{ request()->routeIs('admin.suppliers.items') ? 'is-active' : '' }}">
            <i class="bi bi-tag" aria-hidden="true"></i>{{ __('Items with cost') }}
        </a>
        @endif
        @if($navUser->canAccessAdminModule('warehouses'))
        <a href="{{ route('admin.warehouses.index') }}" class="admin-sidebar__link {{ request()->routeIs('admin.warehouses.*') ? 'is-active' : '' }}">
            <i class="bi bi-house-door" aria-hidden="true"></i>{{ __('Warehouses') }}
        </a>
        @endif
    </div>
</div>
@endif

@if($navUser->canAccessAdminModule('reports'))
<div class="admin-nav-group {{ $reportsOpen ? 'is-open' : '' }}" data-nav-group>
    <button type="button" class="admin-nav-group__toggle" aria-expanded="{{ $reportsOpen ? 'true' : 'false' }}">
        <span class="admin-nav-group__title"><i class="bi bi-bar-chart-line" aria-hidden="true"></i>{{ __('Reports') }}</span>
        <i class="bi bi-chevron-down admin-nav-group__chevron" aria-hidden="true"></i>
    </button>
    <div class="admin-nav-group__panel">
        <a href="{{ route('admin.reports.inventory') }}" class="admin-sidebar__link {{ request()->routeIs('admin.reports.inventory') ? 'is-active' : '' }}">
            <i class="bi bi-clipboard-data" aria-hidden="true"></i>{{ __('Inventory reports') }}
        </a>
        <a href="{{ route('admin.inventory.ledger') }}" class="admin-sidebar__link {{ request()->routeIs('admin.inventory.ledger*') ? 'is-active' : '' }}">
            <i class="bi bi-journal-text" aria-hidden="true"></i>{{ __('Stock ledger') }}
        </a>
        <a href="{{ route('admin.reports.variant-sales') }}" class="admin-sidebar__link {{ request()->routeIs('admin.reports.variant-sales') ? 'is-active' : '' }}">
            <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>{{ __('Sales reports') }}
        </a>
    </div>
</div>
@endif
