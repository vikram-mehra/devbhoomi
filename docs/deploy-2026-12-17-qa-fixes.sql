-- Devbhoomi Naturals: database changes for the 17 Dec 2026 QA fixes
-- Run once in cPanel > phpMyAdmin > (your site database) > SQL tab.
-- Safe to run more than once: every step checks before it changes anything.
-- This does the same job as `php artisan migrate` for these two migrations:
--   2026_12_17_230000_create_newsletter_subscribers_table
--   2026_12_17_231000_fix_blog_seo_titles_from_qa_report

-- 1. Newsletter sign-ups table (needed by the popup form, QA FUI-007)
CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `unsubscribed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `newsletter_subscribers_email_unique` (`email`),
  KEY `newsletter_subscribers_user_id_foreign` (`user_id`),
  CONSTRAINT `newsletter_subscribers_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Blog titles (QA SEO-002 and SEO-013).
--    Only changes a post if its title still matches what the QA test saw.
UPDATE `blog_posts`
SET `meta_title` = 'Pahadi White Bhatt: Traditional Himalayan Soybean'
WHERE `slug` = 'pahadi-white-bhatt-traditional-himalayan-soybean-and-its-benefits'
  AND COALESCE(NULLIF(TRIM(`meta_title`), ''), TRIM(`title`)) = 'White Bhatt Ki Dal: Benefits, Nutrition & Recipes';

UPDATE `blog_posts`
SET `meta_title` = 'Uttarakhand Black Soybean (Kala Bhatt): Benefits & Recipes'
WHERE `slug` = 'uttarakhand-black-soybean-benefits-recipes'
  AND COALESCE(NULLIF(TRIM(`meta_title`), ''), TRIM(`title`)) = 'Buy Pahadi Bhatt Black Soybean Online';

-- 3. Record both migrations as done, so a future `php artisan migrate`
--    (for example on a local copy of this database) doesn't try them again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_17_230000_create_newsletter_subscribers_table', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) AS m
                  WHERE m.`migration` = '2026_12_17_230000_create_newsletter_subscribers_table');

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_17_231000_fix_blog_seo_titles_from_qa_report', MAX(`batch`) FROM `migrations`
WHERE NOT EXISTS (SELECT 1 FROM (SELECT `migration` FROM `migrations`) AS m
                  WHERE m.`migration` = '2026_12_17_231000_fix_blog_seo_titles_from_qa_report');

-- 4. Check: should show the new table (0 rows is fine) and the two blog titles.
SELECT COUNT(*) AS newsletter_rows FROM `newsletter_subscribers`;
SELECT `slug`, `meta_title` FROM `blog_posts`
WHERE `slug` IN ('pahadi-white-bhatt-traditional-himalayan-soybean-and-its-benefits',
                 'uttarakhand-black-soybean-benefits-recipes');
