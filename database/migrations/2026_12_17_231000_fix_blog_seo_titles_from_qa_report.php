<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-off content fixes from the 16 Dec 2026 QA report.
 * Each row is only changed if its page title still matches the problem text
 * the QA test saw, so edits made in the admin panel are never overwritten.
 */
return new class extends Migration
{
    private array $fixes = [
        // SEO-002: two posts shared "White Bhatt Ki Dal: Benefits, Nutrition & Recipes"
        [
            'slug' => 'pahadi-white-bhatt-traditional-himalayan-soybean-and-its-benefits',
            'old' => 'White Bhatt Ki Dal: Benefits, Nutrition & Recipes',
            'new' => 'Pahadi White Bhatt: Traditional Himalayan Soybean',
        ],
        // SEO-013: article titled like a product page
        [
            'slug' => 'uttarakhand-black-soybean-benefits-recipes',
            'old' => 'Buy Pahadi Bhatt Black Soybean Online',
            'new' => 'Uttarakhand Black Soybean (Kala Bhatt): Benefits & Recipes',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('blog_posts') || ! Schema::hasColumn('blog_posts', 'meta_title')) {
            return;
        }

        foreach ($this->fixes as $fix) {
            $post = DB::table('blog_posts')->where('slug', $fix['slug'])->first();
            if (! $post) {
                continue;
            }
            $current = trim((string) ($post->meta_title ?: $post->title));
            if (strcasecmp($current, $fix['old']) === 0) {
                DB::table('blog_posts')->where('id', $post->id)->update(['meta_title' => $fix['new']]);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->fixes as $fix) {
            DB::table('blog_posts')
                ->where('slug', $fix['slug'])
                ->where('meta_title', $fix['new'])
                ->update(['meta_title' => $fix['old']]);
        }
    }
};
