<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `orders` MODIFY `user_id` BIGINT UNSIGNED NULL");
        DB::statement("ALTER TABLE `addresses` MODIFY `user_id` BIGINT UNSIGNED NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE `addresses` MODIFY `user_id` BIGINT UNSIGNED NOT NULL");
        DB::statement("ALTER TABLE `orders` MODIFY `user_id` BIGINT UNSIGNED NOT NULL");
    }
};
