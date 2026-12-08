<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

class AdminMenuAccess
{
    /**
     * Internal roles that can be created and assigned admin panel access.
     *
     * @return array<string, array{label: string, badge_class: string, description: string}>
     */
    public static function internalRoles(): array
    {
        return [
            User::ROLE_ADMIN => [
                'label' => 'Admin',
                'badge_class' => 'admin-chip--danger',
                'description' => 'Full administrator role (all menus selected by default, customizable).',
            ],
            User::ROLE_SEO => [
                'label' => 'SEO',
                'badge_class' => 'admin-chip--success',
                'description' => 'SEO workspace role (SEO, Blog, Pages, Catalog metadata & Homepage FAQs by default).',
            ],
            User::ROLE_STAFF => [
                'label' => 'User (Internal)',
                'badge_class' => 'admin-chip--info',
                'description' => 'Internal staff user with access strictly limited to the assigned menus and pages.',
            ],
        ];
    }

    /**
     * Grouped admin menu/page modules shown in the permission matrix UI.
     *
     * @return array<string, array{label: string, icon: string, items: array<string, array{label: string, description: string, route: string}>}>
     */
    public static function groups(): array
    {
        return [
            'main' => [
                'label' => 'Main',
                'icon' => 'bi-grid',
                'items' => [
                    'dashboard' => [
                        'label' => 'Dashboard',
                        'description' => 'Overview stats, revenue summary, recent orders chart',
                        'route' => 'admin.dashboard',
                    ],
                    'vendors' => [
                        'label' => 'Vendors',
                        'description' => 'Manage vendors, approvals, and commission rates',
                        'route' => 'admin.vendors.index',
                    ],
                ],
            ],
            'users' => [
                'label' => 'Users',
                'icon' => 'bi-people',
                'items' => [
                    'users_admins' => [
                        'label' => 'Admin & Staff Users',
                        'description' => 'Add/edit internal users, roles, and menu access permissions',
                        'route' => 'admin.users.admins',
                    ],
                    'users_customers' => [
                        'label' => 'Customers',
                        'description' => 'View customer accounts, addresses, and order history',
                        'route' => 'admin.users.customers',
                    ],
                ],
            ],
            'catalog' => [
                'label' => 'Catalog',
                'icon' => 'bi-bag',
                'items' => [
                    'menu_items' => [
                        'label' => 'Menu / Services',
                        'description' => 'Header navigation menu and product categories',
                        'route' => 'admin.menu-items.index',
                    ],
                    'products' => [
                        'label' => 'Products',
                        'description' => 'Manage products, variants, pricing, images, and SEO',
                        'route' => 'admin.products.index',
                    ],
                    'variant_labels' => [
                        'label' => 'Variant Labels & Options',
                        'description' => 'Manage weight, pack size, and variant attributes',
                        'route' => 'admin.variant-labels.index',
                    ],
                ],
            ],
            'inventory' => [
                'label' => 'Inventory & ERP',
                'icon' => 'bi-box-seam',
                'items' => [
                    'inventory_dashboard' => [
                        'label' => 'Inventory Dashboard & Stock',
                        'description' => 'Inventory overview, product stock levels, bulk adjust & exports',
                        'route' => 'admin.inventory.dashboard',
                    ],
                    'purchases' => [
                        'label' => 'Purchases',
                        'description' => 'Create and view supplier purchase entries',
                        'route' => 'admin.purchases.index',
                    ],
                    'sales' => [
                        'label' => 'Sales',
                        'description' => 'Create and manage direct/offline sales',
                        'route' => 'admin.sales.index',
                    ],
                    'returns' => [
                        'label' => 'Returns',
                        'description' => 'Review and process customer return/refund requests',
                        'route' => 'admin.returns.index',
                    ],
                    'suppliers' => [
                        'label' => 'Suppliers & Cost Items',
                        'description' => 'Manage suppliers and item purchase costs',
                        'route' => 'admin.suppliers.index',
                    ],
                    'warehouses' => [
                        'label' => 'Warehouses',
                        'description' => 'Manage warehouses and stock transfers',
                        'route' => 'admin.warehouses.index',
                    ],
                    'reports' => [
                        'label' => 'Reports & Stock Ledger',
                        'description' => 'Inventory reports, stock ledger, and variant sales reports',
                        'route' => 'admin.reports.inventory',
                    ],
                ],
            ],
            'storefront' => [
                'label' => 'Storefront & Marketing',
                'icon' => 'bi-shop',
                'items' => [
                    'orders' => [
                        'label' => 'Orders & Shipments',
                        'description' => 'Manage orders, invoices, labels, status & courier shipments',
                        'route' => 'admin.orders.index',
                    ],
                    'prepayment_orders' => [
                        'label' => 'Prepayment Orders',
                        'description' => 'View unpaid orders, edit order details, and generate payment links',
                        'route' => 'admin.prepayment-orders.index',
                    ],
                    'cart_items' => [
                        'label' => 'Customer Carts',
                        'description' => 'View abandoned/active customer cart items',
                        'route' => 'admin.cart-items.index',
                    ],
                    'showcase' => [
                        'label' => 'Showcase (Home Promo & Hero Slider)',
                        'description' => 'Manage homepage promo cards and hero slider banners',
                        'route' => 'admin.showcase.home-promo.index',
                    ],
                    'coupons' => [
                        'label' => 'Coupons',
                        'description' => 'Create and manage discount coupons',
                        'route' => 'admin.coupons.index',
                    ],
                    'cart_spend_offers' => [
                        'label' => 'Cart spend offers',
                        'description' => 'Buy more, save more progress and automatic cart discounts',
                        'route' => 'admin.cart-spend-offers.index',
                    ],
                    'flash_sales' => [
                        'label' => 'Flash Sales',
                        'description' => 'Configure time-limited flash sales',
                        'route' => 'admin.flash-sales.index',
                    ],
                    'reviews' => [
                        'label' => 'Product Reviews',
                        'description' => 'Approve, hide, or delete customer product reviews',
                        'route' => 'admin.reviews.index',
                    ],
                ],
            ],
            'content' => [
                'label' => 'Content & SEO',
                'icon' => 'bi-journal-richtext',
                'items' => [
                    'blog_posts' => [
                        'label' => 'Blog',
                        'description' => 'Create, edit, and publish blog articles',
                        'route' => 'admin.blog-posts.index',
                    ],
                    'about_page' => [
                        'label' => 'About Page',
                        'description' => 'Edit About Us page content, gallery, and SEO',
                        'route' => 'admin.about-page.edit',
                    ],
                    'contact_page' => [
                        'label' => 'Contact Page & Inquiries',
                        'description' => 'Edit Contact page content and manage customer inquiries',
                        'route' => 'admin.contact-page.edit',
                    ],
                    'seo' => [
                        'label' => 'SEO Settings & Audit',
                        'description' => 'Global SEO meta, robots, sitemaps, and SEO audit reports',
                        'route' => 'admin.seo.index',
                    ],
                ],
            ],
            'system' => [
                'label' => 'System & Settings',
                'icon' => 'bi-gear',
                'items' => [
                    'shipping_settings' => [
                        'label' => 'Shipping Settings',
                        'description' => 'Configure shipping rates, slabs, and rules',
                        'route' => 'admin.shipping-settings.edit',
                    ],
                    'courier_partners' => [
                        'label' => 'Courier Partners',
                        'description' => 'View and configure courier integrations',
                        'route' => 'admin.courier-partners.index',
                    ],
                    'pincodes' => [
                        'label' => 'Pincodes',
                        'description' => 'Manage serviceable pincodes and CSV imports',
                        'route' => 'admin.pincodes.index',
                    ],
                    'settings_faqs' => [
                        'label' => 'Homepage FAQs',
                        'description' => 'Manage Homepage FAQ items only (without full settings)',
                        'route' => 'admin.settings.edit',
                    ],
                    'settings' => [
                        'label' => 'Platform Settings (Full)',
                        'description' => 'Full platform, company, GST, social, and FAQ settings',
                        'route' => 'admin.settings.edit',
                    ],
                ],
            ],
        ];
    }

    /**
     * Flat map of all valid module keys => module definition.
     *
     * @return array<string, array{label: string, description: string, route: string, group: string}>
     */
    public static function allModules(): array
    {
        $flat = [];
        foreach (self::groups() as $groupKey => $group) {
            foreach ($group['items'] as $key => $item) {
                $item['group'] = $groupKey;
                $flat[$key] = $item;
            }
        }

        return $flat;
    }

    /**
     * @return list<string>
     */
    public static function allKeys(): array
    {
        return array_keys(self::allModules());
    }

    /**
     * Default module keys for each role when `admin_permissions` is null or selected in UI presets.
     *
     * @return list<string>
     */
    public static function defaultsForRole(string $role): array
    {
        return match ($role) {
            User::ROLE_ADMIN => self::allKeys(),
            User::ROLE_SEO => [
                'menu_items',
                'products',
                'blog_posts',
                'about_page',
                'contact_page',
                'seo',
                'settings_faqs',
            ],
            User::ROLE_STAFF => [
                'dashboard',
            ],
            default => [],
        };
    }

    /**
     * Sanitize an incoming list of permission keys.
     *
     * @param  array<int, mixed>|null  $keys
     * @return list<string>
     */
    public static function sanitize(?array $keys): array
    {
        if (! is_array($keys)) {
            return [];
        }

        $valid = array_flip(self::allKeys());
        $clean = [];
        foreach ($keys as $key) {
            if (is_string($key) && isset($valid[$key])) {
                $clean[$key] = true;
            }
        }

        // Having full Platform Settings also implies Homepage FAQs access
        if (isset($clean['settings'])) {
            $clean['settings_faqs'] = true;
        }

        return array_keys($clean);
    }

    /**
     * Map an admin route name to the acceptable module keys (OR logic: having any listed key grants access).
     * Returns null if route is not an admin route.
     *
     * @return list<string>|null
     */
    public static function requiredModulesForRoute(?string $routeName): ?array
    {
        if (! $routeName || ! Str::startsWith($routeName, 'admin.')) {
            return null;
        }

        // Exact matches first
        $exactMap = [
            'admin.dashboard' => ['dashboard'],
            'admin.users.index' => ['users_admins', 'users_customers'],
            'admin.users.admins' => ['users_admins'],
            'admin.users.create' => ['users_admins'],
            'admin.users.store' => ['users_admins'],
            'admin.users.edit' => ['users_admins'],
            'admin.users.update' => ['users_admins'],
            'admin.users.role' => ['users_admins'],
            'admin.users.destroy' => ['users_admins'],
            'admin.users.customers' => ['users_customers'],
            'admin.users.show' => ['users_customers'],
            'admin.inventory.api.variants' => ['inventory_dashboard', 'purchases', 'sales', 'warehouses', 'reports', 'products'],
            'admin.inventory.ledger' => ['reports'],
            'admin.inventory.ledger.adjust' => ['reports'],
            'admin.settings.edit' => ['settings', 'settings_faqs'],
            'admin.settings.update' => ['settings', 'settings_faqs'],
        ];

        if (isset($exactMap[$routeName])) {
            return $exactMap[$routeName];
        }

        // Prefix matches
        $prefixMap = [
            'admin.vendors.' => ['vendors'],
            'admin.users.' => ['users_admins'],
            'admin.menu-items.' => ['menu_items'],
            'admin.categories.' => ['menu_items'],
            'admin.products.' => ['products'],
            'admin.variant-labels.' => ['variant_labels'],
            'admin.variant-options.' => ['variant_labels'],
            'admin.inventory.' => ['inventory_dashboard'],
            'admin.purchases.' => ['purchases'],
            'admin.sales.' => ['sales'],
            'admin.returns.' => ['returns'],
            'admin.suppliers.' => ['suppliers'],
            'admin.warehouses.' => ['warehouses'],
            'admin.reports.' => ['reports'],
            'admin.orders.' => ['orders'],
            'admin.prepayment-orders.' => ['prepayment_orders'],
            'admin.cart-items.' => ['cart_items'],
            'admin.showcase.' => ['showcase'],
            'admin.banners.' => ['showcase'],
            'admin.coupons.' => ['coupons'],
            'admin.cart-spend-offers.' => ['cart_spend_offers', 'coupons'],
            'admin.flash-sales.' => ['flash_sales'],
            'admin.reviews.' => ['reviews'],
            'admin.blog-posts.' => ['blog_posts'],
            'admin.about-page.' => ['about_page'],
            'admin.contact-page.' => ['contact_page'],
            'admin.contact-inquiries.' => ['contact_page'],
            'admin.seo.' => ['seo'],
            'admin.shipping-settings.' => ['shipping_settings'],
            'admin.courier-partners.' => ['courier_partners'],
            'admin.pincodes.' => ['pincodes'],
            'admin.settings.' => ['settings', 'settings_faqs'],
        ];

        foreach ($prefixMap as $prefix => $modules) {
            if (Str::startsWith($routeName, $prefix)) {
                return $modules;
            }
        }

        // Unknown admin route: restrict to full admin (users_admins or admin role)
        return ['settings'];
    }

    /**
     * Routes restricted from SEO-only role (read/SEO-edit only protection on catalog/pages).
     */
    public static function isRestrictedForSeoRole(?string $routeName): bool
    {
        if (! $routeName) {
            return false;
        }

        $restricted = [
            'admin.menu-items.store',
            'admin.menu-items.reorder',
            'admin.menu-items.destroy',
            'admin.products.variants.generate-matrix',
            'admin.products.create',
            'admin.products.store',
            'admin.products.destroy',
            'admin.products.toggle',
            'admin.products.featured',
            'admin.products.stock-adjust',
            'admin.about-page.gallery.destroy',
            'admin.contact-inquiries.read',
        ];

        return in_array($routeName, $restricted, true);
    }

    /**
     * Resolve the best default admin home route for the given user.
     */
    public static function defaultHomeRoute(User $user): string
    {
        // SEO users prefer SEO page if they don't have dashboard
        if ($user->isSeo() && ! $user->canAccessAdminModule('dashboard') && $user->canAccessAdminModule('seo')) {
            return 'admin.seo.index';
        }

        if ($user->canAccessAdminModule('dashboard')) {
            return 'admin.dashboard';
        }

        $modules = self::allModules();
        foreach ($user->effectiveAdminPermissions() as $key) {
            if (isset($modules[$key]['route'])) {
                return $modules[$key]['route'];
            }
        }

        return 'market.home';
    }
}
