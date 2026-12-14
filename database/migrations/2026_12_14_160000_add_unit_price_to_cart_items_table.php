<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddUnitPriceToCartItemsTable extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('cart_items') || Schema::hasColumn('cart_items', 'unit_price')) {
            return;
        }

        Schema::table('cart_items', function (Blueprint $table) {
            $table->decimal('unit_price', 12, 2)->nullable()->after('qty');
        });

        $items = \App\Models\CartItem::query()
            ->whereNull('unit_price')
            ->with('variant.product.flashSale')
            ->get();

        foreach ($items as $item) {
            $variant = $item->variant;
            if (! $variant) {
                continue;
            }
            $item->unit_price = \App\Support\Rupee::round($variant->effectivePrice());
            $item->save();
        }
    }

    public function down()
    {
        if (! Schema::hasTable('cart_items') || ! Schema::hasColumn('cart_items', 'unit_price')) {
            return;
        }

        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });
    }
}
