<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('flash_sales', 'discount_percent')) {
            DB::statement("ALTER TABLE `flash_sales` ADD COLUMN `discount_percent` DECIMAL(5, 2) NULL AFTER `product_id`");
        }
        DB::statement("ALTER TABLE `flash_sales` MODIFY `sale_price` DECIMAL(12, 2) NULL");
    }

    public function down(): void
    {
        if (Schema::hasColumn('flash_sales', 'discount_percent')) {
            DB::statement("ALTER TABLE `flash_sales` DROP COLUMN `discount_percent`");
        }
        DB::statement("ALTER TABLE `flash_sales` MODIFY `sale_price` DECIMAL(12, 2) NOT NULL");
    }
};
