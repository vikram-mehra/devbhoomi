<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_links')) {
            Schema::create('payment_links', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('token', 64)->unique();
                $table->string('url', 500);
                $table->decimal('amount', 12, 2)->default(0);
                $table->string('status', 20)->default('active')->index(); // active, paid, expired, cancelled
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->string('payment_ref', 120)->nullable();
                $table->timestamps();

                $table->index(['order_id', 'status']);
            });
        }

        // Migrate any existing payment_link_* values from orders table before dropping them
        if (Schema::hasColumn('orders', 'payment_link_token')) {
            $existingOrders = DB::table('orders')
                ->whereNotNull('payment_link_token')
                ->where('payment_link_token', '!=', '')
                ->get(['id', 'payment_link_token', 'payment_link_url', 'payment_link_expires_at', 'payment_link_sent_at', 'total', 'wallet_used', 'payment_status', 'payment_ref', 'razorpay_payment_id']);

            foreach ($existingOrders as $ord) {
                $exists = DB::table('payment_links')->where('token', $ord->payment_link_token)->exists();
                if ($exists) {
                    continue;
                }
                $amount = max(0, (float) $ord->total - (float) ($ord->wallet_used ?? 0));
                $status = $ord->payment_status === 'paid' ? 'paid' : 'active';
                DB::table('payment_links')->insert([
                    'order_id' => $ord->id,
                    'created_by' => null,
                    'token' => $ord->payment_link_token,
                    'url' => $ord->payment_link_url ?: url('/pay/link/'.$ord->payment_link_token),
                    'amount' => $amount,
                    'status' => $status,
                    'expires_at' => $ord->payment_link_expires_at,
                    'sent_at' => $ord->payment_link_sent_at,
                    'paid_at' => $status === 'paid' ? now() : null,
                    'payment_ref' => $ord->razorpay_payment_id ?: $ord->payment_ref,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            Schema::table('orders', function (Blueprint $table) {
                foreach (['payment_link_sent_at', 'payment_link_expires_at', 'payment_link_url', 'payment_link_token'] as $col) {
                    if (Schema::hasColumn('orders', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_links');
    }
};
