<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('abandoned_cart_reminders')) {
            Schema::create('abandoned_cart_reminders', function (Blueprint $table) {
                $table->id();
                $table->string('type', 16); // 'cart' or 'order'
                $table->string('target_key', 64)->unique(); // 'cart:{user_id}' or 'order:{order_id}'
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnDelete();
                $table->string('claim_token', 36)->nullable()->index();
                $table->timestamp('claimed_at')->nullable();
                $table->timestamp('stage_1_sent_at')->nullable();
                $table->timestamp('stage_2_sent_at')->nullable();
                $table->timestamp('stage_3_sent_at')->nullable();
                $table->timestamps();

                $table->index(['type', 'user_id']);
                $table->index(['type', 'order_id']);
            });
        }

        // 1. Backfill existing cart reminder tracking from cart_items (1 row per user)
        if (Schema::hasColumn('cart_items', 'abandoned_cart_reminder_sent_at')) {
            $hasStage2 = Schema::hasColumn('cart_items', 'abandoned_cart_reminder_2_sent_at');
            $hasStage3 = Schema::hasColumn('cart_items', 'abandoned_cart_reminder_3_sent_at');

            $select = [
                'user_id',
                DB::raw('MAX(abandoned_cart_reminder_claim) as claim_token'),
                DB::raw('MAX(abandoned_cart_reminder_claimed_at) as claimed_at'),
                DB::raw('MAX(abandoned_cart_reminder_sent_at) as stage_1_sent_at'),
                $hasStage2 ? DB::raw('MAX(abandoned_cart_reminder_2_sent_at) as stage_2_sent_at') : DB::raw('NULL as stage_2_sent_at'),
                $hasStage3 ? DB::raw('MAX(abandoned_cart_reminder_3_sent_at) as stage_3_sent_at') : DB::raw('NULL as stage_3_sent_at'),
            ];

            $cartRows = DB::table('cart_items')
                ->select($select)
                ->whereNotNull('user_id')
                ->where(function ($q) use ($hasStage2, $hasStage3) {
                    $q->whereNotNull('abandoned_cart_reminder_claim')
                        ->orWhereNotNull('abandoned_cart_reminder_sent_at');
                    if ($hasStage2) {
                        $q->orWhereNotNull('abandoned_cart_reminder_2_sent_at');
                    }
                    if ($hasStage3) {
                        $q->orWhereNotNull('abandoned_cart_reminder_3_sent_at');
                    }
                })
                ->groupBy('user_id')
                ->get();

            $now = now();
            foreach ($cartRows as $row) {
                DB::table('abandoned_cart_reminders')->insertOrIgnore([
                    'type' => 'cart',
                    'target_key' => 'cart:'.$row->user_id,
                    'user_id' => $row->user_id,
                    'order_id' => null,
                    'claim_token' => $row->claim_token,
                    'claimed_at' => $row->claimed_at,
                    'stage_1_sent_at' => $row->stage_1_sent_at,
                    'stage_2_sent_at' => $row->stage_2_sent_at,
                    'stage_3_sent_at' => $row->stage_3_sent_at,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->dropReminderColumnsFrom('cart_items');
        }

        // 2. Backfill existing unpaid order reminder tracking from orders (1 row per order)
        if (Schema::hasColumn('orders', 'abandoned_cart_reminder_sent_at')) {
            $hasStage2 = Schema::hasColumn('orders', 'abandoned_cart_reminder_2_sent_at');
            $hasStage3 = Schema::hasColumn('orders', 'abandoned_cart_reminder_3_sent_at');

            $orderRows = DB::table('orders')
                ->where(function ($q) use ($hasStage2, $hasStage3) {
                    $q->whereNotNull('abandoned_cart_reminder_claim')
                        ->orWhereNotNull('abandoned_cart_reminder_sent_at');
                    if ($hasStage2) {
                        $q->orWhereNotNull('abandoned_cart_reminder_2_sent_at');
                    }
                    if ($hasStage3) {
                        $q->orWhereNotNull('abandoned_cart_reminder_3_sent_at');
                    }
                })
                ->get([
                    'id',
                    'user_id',
                    'abandoned_cart_reminder_claim',
                    'abandoned_cart_reminder_claimed_at',
                    'abandoned_cart_reminder_sent_at',
                    ...($hasStage2 ? ['abandoned_cart_reminder_2_sent_at'] : []),
                    ...($hasStage3 ? ['abandoned_cart_reminder_3_sent_at'] : []),
                ]);

            $now = now();
            foreach ($orderRows as $row) {
                DB::table('abandoned_cart_reminders')->insertOrIgnore([
                    'type' => 'order',
                    'target_key' => 'order:'.$row->id,
                    'user_id' => $row->user_id,
                    'order_id' => $row->id,
                    'claim_token' => $row->abandoned_cart_reminder_claim,
                    'claimed_at' => $row->abandoned_cart_reminder_claimed_at,
                    'stage_1_sent_at' => $row->abandoned_cart_reminder_sent_at,
                    'stage_2_sent_at' => $hasStage2 ? ($row->abandoned_cart_reminder_2_sent_at ?? null) : null,
                    'stage_3_sent_at' => $hasStage3 ? ($row->abandoned_cart_reminder_3_sent_at ?? null) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->dropReminderColumnsFrom('orders');
        }
    }

    public function down(): void
    {
        foreach (['cart_items', 'orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'abandoned_cart_reminder_claim')) {
                    $table->string('abandoned_cart_reminder_claim', 36)->nullable()->index();
                }
                if (! Schema::hasColumn($tableName, 'abandoned_cart_reminder_claimed_at')) {
                    $table->timestamp('abandoned_cart_reminder_claimed_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'abandoned_cart_reminder_sent_at')) {
                    $table->timestamp('abandoned_cart_reminder_sent_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'abandoned_cart_reminder_2_sent_at')) {
                    $table->timestamp('abandoned_cart_reminder_2_sent_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'abandoned_cart_reminder_3_sent_at')) {
                    $table->timestamp('abandoned_cart_reminder_3_sent_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('abandoned_cart_reminders')) {
            foreach (DB::table('abandoned_cart_reminders')->where('type', 'cart')->whereNotNull('user_id')->get() as $r) {
                DB::table('cart_items')->where('user_id', $r->user_id)->update([
                    'abandoned_cart_reminder_claim' => $r->claim_token,
                    'abandoned_cart_reminder_claimed_at' => $r->claimed_at,
                    'abandoned_cart_reminder_sent_at' => $r->stage_1_sent_at,
                    'abandoned_cart_reminder_2_sent_at' => $r->stage_2_sent_at,
                    'abandoned_cart_reminder_3_sent_at' => $r->stage_3_sent_at,
                ]);
            }
            foreach (DB::table('abandoned_cart_reminders')->where('type', 'order')->whereNotNull('order_id')->get() as $r) {
                DB::table('orders')->where('id', $r->order_id)->update([
                    'abandoned_cart_reminder_claim' => $r->claim_token,
                    'abandoned_cart_reminder_claimed_at' => $r->claimed_at,
                    'abandoned_cart_reminder_sent_at' => $r->stage_1_sent_at,
                    'abandoned_cart_reminder_2_sent_at' => $r->stage_2_sent_at,
                    'abandoned_cart_reminder_3_sent_at' => $r->stage_3_sent_at,
                ]);
            }
        }

        Schema::dropIfExists('abandoned_cart_reminders');
    }

    private function dropReminderColumnsFrom(string $tableName): void
    {
        try {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropIndex(['abandoned_cart_reminder_claim']);
            });
        } catch (\Throwable $e) {
            // Index may already not exist
        }

        $cols = array_values(array_filter([
            'abandoned_cart_reminder_claim',
            'abandoned_cart_reminder_claimed_at',
            'abandoned_cart_reminder_sent_at',
            'abandoned_cart_reminder_2_sent_at',
            'abandoned_cart_reminder_3_sent_at',
        ], fn (string $c) => Schema::hasColumn($tableName, $c)));

        if ($cols !== []) {
            if (DB::getDriverName() === 'sqlite') {
                foreach ($cols as $col) {
                    DB::statement('ALTER TABLE "'.$tableName.'" DROP COLUMN "'.$col.'"');
                }
            } else {
                Schema::table($tableName, function (Blueprint $table) use ($cols) {
                    $table->dropColumn($cols);
                });
            }
        }
    }
};
