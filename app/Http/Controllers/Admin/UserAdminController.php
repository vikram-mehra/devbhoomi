<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminMenuAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserAdminController extends Controller
{
    public function index(Request $request)
    {
        if ($request->get('type') === 'admin' || ! auth()->user()->canAccessAdminModule('users_customers')) {
            return $this->admins($request);
        }

        return redirect()->route('admin.users.customers');
    }

    public function admins(Request $request)
    {
        $type = 'admin';
        $q = User::query()->whereNotIn('role', ['user', 'customer']);

        if ($request->filled('q')) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $request->get('q')).'%';
            $q->where(function ($qq) use ($term) {
                $qq->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('role', 'like', $term);
            });
        }

        $users = $q->orderByDesc('id')->paginate(30)->withQueryString();
        $allModules = AdminMenuAccess::allModules();
        $totalModules = count($allModules);

        return view('admin.users', compact('users', 'type', 'allModules', 'totalModules'));
    }

    public function create()
    {
        $user = null;
        $roles = AdminMenuAccess::internalRoles();
        $permissionGroups = AdminMenuAccess::groups();
        $roleDefaults = [
            User::ROLE_ADMIN => AdminMenuAccess::defaultsForRole(User::ROLE_ADMIN),
            User::ROLE_SEO => AdminMenuAccess::defaultsForRole(User::ROLE_SEO),
            User::ROLE_STAFF => AdminMenuAccess::defaultsForRole(User::ROLE_STAFF),
        ];
        $defaultRole = old('role', User::ROLE_STAFF);
        $selectedPermissions = old('permissions', AdminMenuAccess::defaultsForRole($defaultRole));

        return view('admin.users-form', compact('user', 'roles', 'permissionGroups', 'roleDefaults', 'selectedPermissions'));
    }

    public function store(Request $request)
    {
        $validKeys = AdminMenuAccess::allKeys();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:24'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_SEO, User::ROLE_STAFF])],
            'account_status' => ['required', Rule::in([User::ACCOUNT_ACTIVE, User::ACCOUNT_INACTIVE])],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::in($validKeys)],
        ], [
            'permissions.required' => __('Please select at least one menu/page for this user.'),
            'permissions.min' => __('Please select at least one menu/page for this user.'),
        ]);

        $permissions = AdminMenuAccess::sanitize($data['permissions']);

        $user = User::create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'admin_permissions' => $permissions,
            'account_status' => $data['account_status'],
            'email_verified_at' => now(),
        ]);

        return redirect()
            ->route('admin.users.admins')
            ->with('status', __('Internal user ":name" added with :count menu/page permissions.', [
                'name' => $user->name,
                'count' => count($permissions),
            ]));
    }

    public function edit(User $user)
    {
        $roles = AdminMenuAccess::internalRoles();
        $permissionGroups = AdminMenuAccess::groups();
        $roleDefaults = [
            User::ROLE_ADMIN => AdminMenuAccess::defaultsForRole(User::ROLE_ADMIN),
            User::ROLE_SEO => AdminMenuAccess::defaultsForRole(User::ROLE_SEO),
            User::ROLE_STAFF => AdminMenuAccess::defaultsForRole(User::ROLE_STAFF),
        ];
        $selectedPermissions = old('permissions', $user->effectiveAdminPermissions());

        return view('admin.users-form', compact('user', 'roles', 'permissionGroups', 'roleDefaults', 'selectedPermissions'));
    }

    public function update(Request $request, User $user)
    {
        $validKeys = AdminMenuAccess::allKeys();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:24'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_SEO, User::ROLE_STAFF])],
            'account_status' => ['required', Rule::in([User::ACCOUNT_ACTIVE, User::ACCOUNT_INACTIVE])],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::in($validKeys)],
        ], [
            'permissions.required' => __('Please select at least one menu/page for this user.'),
            'permissions.min' => __('Please select at least one menu/page for this user.'),
        ]);

        $permissions = AdminMenuAccess::sanitize($data['permissions']);

        // Self-lockout safeguards
        if ($user->id === auth()->id()) {
            if ($data['account_status'] !== User::ACCOUNT_ACTIVE) {
                return back()->withInput()->with('error', __('You cannot deactivate your own account.'));
            }
            if (! in_array('users_admins', $permissions, true)) {
                return back()->withInput()->with('error', __('You cannot remove Admin & Staff Users access from your own account.'));
            }
        }

        $payload = [
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            'role' => $data['role'],
            'admin_permissions' => $permissions,
            'account_status' => $data['account_status'],
        ];

        if (! $user->email_verified_at) {
            $payload['email_verified_at'] = now();
        }

        if (filled($data['password'] ?? null)) {
            $payload['password'] = Hash::make($data['password']);
        }

        $user->update($payload);

        return redirect()
            ->route('admin.users.admins')
            ->with('status', __('Access & profile updated for ":name" (:count menus/pages).', [
                'name' => $user->name,
                'count' => count($permissions),
            ]));
    }

    public function customers(Request $request)
    {
        $type = 'customer';
        $q = User::query()->whereIn('role', ['user', 'customer'])->withCount('orders');

        if ($request->filled('q')) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $request->get('q')).'%';
            $q->where(function ($qq) use ($term) {
                $qq->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        $users = $q->orderByDesc('id')->paginate(30)->withQueryString();

        return view('admin.users', compact('users', 'type'));
    }

    public function show(User $user)
    {
        $user->load([
            'addresses',
            'orders' => function ($query) {
                $query->with(['items.variant.product', 'shippingAddress'])->latest()->take(10);
            },
        ]);

        $ordersCount = $user->orders()->count();
        $totalSpent = (float) $user->orders()->where('payment_status', 'paid')->sum('total');

        return view('admin.user-details', compact('user', 'ordersCount', 'totalSpent'));
    }

    public function updateRole(Request $request, User $user)
    {
        $request->validate(['role' => 'required|in:user,vendor,staff,admin,seo']);
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Cannot change your own role here.');
        }

        $newRole = $request->role;
        $update = ['role' => $newRole];

        if (in_array($newRole, [User::ROLE_USER, User::ROLE_VENDOR], true)) {
            $update['admin_permissions'] = null;
        } elseif ($user->admin_permissions === null || $user->role !== $newRole) {
            $update['admin_permissions'] = AdminMenuAccess::defaultsForRole($newRole);
        }

        $user->update($update);

        return back()->with('status', __('Role updated to :role.', ['role' => $newRole]));
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', __('You cannot delete your own account.'));
        }

        DB::transaction(function () use ($user) {
            // 1. If user is vendor, delete products and vendor profile
            if ($user->vendor) {
                $vendor = $user->vendor;
                foreach ($vendor->products as $product) {
                    $product->load('images', 'variants');
                    foreach ($product->images as $im) {
                        if ($im->path && !Str::startsWith($im->path, ['http://', 'https://'])) {
                            Storage::disk('public')->delete($im->path);
                        }
                    }
                    foreach ($product->variants as $v) {
                        if ($v->image && !Str::startsWith($v->image, ['http://', 'https://'])) {
                            Storage::disk('public')->delete($v->image);
                        }
                    }
                    $product->delete();
                }
                $vendor->delete();
            }

            // 2. Orders and all order-related data
            $orderIds = DB::table('orders')->where('user_id', $user->id)->pluck('id');
            if ($orderIds->isNotEmpty()) {
                // Break circular FK between orders and shipping_addresses
                DB::table('orders')->whereIn('id', $orderIds)->update(['shipping_address_id' => null]);

                // Shipments and their tracking events
                $shipmentIds = DB::table('shipments')->whereIn('order_id', $orderIds)->pluck('id');
                if ($shipmentIds->isNotEmpty()) {
                    DB::table('shipment_tracking_events')->whereIn('shipment_id', $shipmentIds)->delete();
                    DB::table('shipments')->whereIn('id', $shipmentIds)->delete();
                }

                DB::table('order_tracking_events')->whereIn('order_id', $orderIds)->delete();
                DB::table('shipping_addresses')->whereIn('order_id', $orderIds)->delete();
                DB::table('order_items')->whereIn('order_id', $orderIds)->delete();
                DB::table('order_activity_logs')->whereIn('order_id', $orderIds)->delete();
                DB::table('payment_links')->whereIn('order_id', $orderIds)->delete();
                DB::table('abandoned_cart_reminders')->whereIn('order_id', $orderIds)->delete();
                DB::table('coupon_usages')->whereIn('order_id', $orderIds)->delete();
                DB::table('returns')->whereIn('order_id', $orderIds)->delete();
                DB::table('orders')->whereIn('id', $orderIds)->delete();
            }

            // 3. User direct relations
            DB::table('order_activity_logs')->where('user_id', $user->id)->delete();
            DB::table('coupon_usages')->where('user_id', $user->id)->delete();
            DB::table('returns')->where('user_id', $user->id)->delete();
            DB::table('reviews')->where('user_id', $user->id)->delete();
            DB::table('cart_items')->where('user_id', $user->id)->delete();
            DB::table('abandoned_cart_reminders')->where('user_id', $user->id)->delete();
            DB::table('wishlists')->where('user_id', $user->id)->delete();
            DB::table('addresses')->where('user_id', $user->id)->delete();
            DB::table('wallet_transactions')->where('user_id', $user->id)->delete();
            DB::table('chat_messages')->where('user_id', $user->id)->delete();
            DB::table('email_verification_otps')->where('user_id', $user->id)->delete();
            DB::table('password_resets')->where('email', $user->email)->delete();

            // Nullify audit logs where user was admin
            DB::table('inventory_logs')->where('admin_user_id', $user->id)->update(['admin_user_id' => null]);
            DB::table('purchases')->where('admin_user_id', $user->id)->update(['admin_user_id' => null]);
            DB::table('sales')->where('admin_user_id', $user->id)->update(['admin_user_id' => null]);
            DB::table('stock_movements')->where('admin_user_id', $user->id)->update(['admin_user_id' => null]);
            DB::table('warehouse_transfers')->where('admin_user_id', $user->id)->update(['admin_user_id' => null]);
            DB::table('payment_links')->where('created_by', $user->id)->update(['created_by' => null]);

            // Tokens
            $user->tokens()->delete();

            // Avatar file
            if ($user->avatar && !Str::startsWith($user->avatar, ['http://', 'https://'])) {
                Storage::disk('public')->delete($user->avatar);
            }

            // Delete user
            $user->delete();
        });

        return back()->with('status', __('User and all associated data have been permanently deleted.'));
    }
}
