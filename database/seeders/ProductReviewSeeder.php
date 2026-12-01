<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ProductReviewSeeder extends Seeder
{
    public function run(): void
    {
        $specificReviews = [
            // 1. Pahadi Red Rice
            'Pahadi Red Rice' => [
                [
                    'name' => 'Meenakshi Joshi',
                    'email' => 'reviews.meenakshi.joshi@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Reminds me of our village in Almora!',
                    'body' => 'Very authentic unpolished red rice. The nutty flavor and aroma while boiling is just unmistakable. I soak it for about 45 mins before pressure cooking (gives 4 whistles) and it turns out soft yet distinct grains. Highly recommend for daily health.',
                    'days_ago' => 42,
                ],
                [
                    'name' => 'Rajesh Negi',
                    'email' => 'reviews.rajesh.negi@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Great for diabetics, full of natural fiber',
                    'body' => 'Switched from regular polished white rice to this Pahadi red rice on doctor\'s recommendation. Sugar levels have stayed much better. Quality is clean with zero stones or dust. Will keep reordering.',
                    'days_ago' => 28,
                ],
                [
                    'name' => 'Dr. Sunita Rao',
                    'email' => 'reviews.sunita.rao@devbhoominaturals.local',
                    'rating' => 4,
                    'title' => 'Authentic quality, cooks nicely with a little extra water',
                    'body' => 'Genuine pahadi rice. Just a small tip for new buyers: it needs slightly more water (around 1:2.5 ratio) and a bit more cooking time than hybrid basmati, but the earthy taste and light feeling after eating is totally worth it.',
                    'days_ago' => 14,
                ],
                [
                    'name' => 'Rohit Semwal',
                    'email' => 'reviews.rohit.semwal@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Pure and fresh packaging',
                    'body' => 'Arrived well sealed in thick pouch. Tastes delicious with simple yellow dal or Pahadi bhatt ki churkani. Proud to see such pure organic produce from Uttarakhand.',
                    'days_ago' => 5,
                ],
            ],

            // 2. Pahadi Chitra Rajma
            'Pahadi Chitra Rajma' => [
                [
                    'name' => 'Anita Rawat',
                    'email' => 'reviews.anita.rawat@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Melts in mouth without feeling heavy',
                    'body' => 'Anyone from Uttarakhand knows Chitra rajma from hills is different from plain market rajma. This cooked in just 3-4 whistles after overnight soaking. The gravy became naturally thick and buttery. Whole family enjoyed Sunday lunch!',
                    'days_ago' => 55,
                ],
                [
                    'name' => 'Pradeep Uniyal',
                    'email' => 'reviews.pradeep.uniyal@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Authentic Harsil / Chakrata taste',
                    'body' => 'First time trying Devbhoomi Naturals and I am very satisfied. Rajma grains are uniform, no coloring or chemical polish on hands. Tastes super sweet and earthy.',
                    'days_ago' => 36,
                ],
                [
                    'name' => 'Neha Kapoor',
                    'email' => 'reviews.neha.kapoor@devbhoominaturals.local',
                    'rating' => 4,
                    'title' => 'Very tasty and easy to digest',
                    'body' => 'Regular rajma usually causes bloating, but pahadi chitra rajma is surprisingly light on stomach. Cooked with simple ginger-garlic and hing tadka. Packaging was also very neat.',
                    'days_ago' => 19,
                ],
                [
                    'name' => 'Vikas Bhandari',
                    'email' => 'reviews.vikas.bhandari@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Pure hill quality, fast cooking',
                    'body' => 'Cooked beautifully within 20 mins. The skin did not peel off and remained intact. Perfect texture with steamed basmati rice. 5 stars from Dehradun!',
                    'days_ago' => 7,
                ],
            ],

            // 3. Pahadi Red Rajma
            'Pahadi Red Rajma' => [
                [
                    'name' => 'Harish Chandra Bhatt',
                    'email' => 'reviews.harish.chandra.bhatt@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Best Munsiyari style red rajma',
                    'body' => 'If you love deep, rich and flavorful rajma, go for this red one. It has that distinctive dark color and intense taste. Cooked it in an iron kadhai with jakhiya tadka, taste was just divine.',
                    'days_ago' => 60,
                ],
                [
                    'name' => 'Sangeeta Bisht',
                    'email' => 'reviews.sangeeta.bisht@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Superb taste, no artificial polish',
                    'body' => 'You can tell right away it\'s sourced directly from farmers. Natural small-to-medium grains without any shiny wax polish. It took 4-5 whistles and became completely soft and creamy.',
                    'days_ago' => 32,
                ],
                [
                    'name' => 'Mohit Chauhan',
                    'email' => 'reviews.mohit.chauhan@devbhoominaturals.local',
                    'rating' => 4,
                    'title' => 'Good authentic pulses',
                    'body' => 'Rich flavor and very wholesome. Needed soaking for 7-8 hours for best softness, so plan ahead. Once cooked, the aroma fills the kitchen. Very satisfied with delivery.',
                    'days_ago' => 16,
                ],
                [
                    'name' => 'Kavita Gairola',
                    'email' => 'reviews.kavita.gairola@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Traditional taste after a long time',
                    'body' => 'Living in Gurgaon we really miss the authentic pahadi rajma from back home. Devbhoomi delivered fresh batch within 3 days. Tastes like home.',
                    'days_ago' => 4,
                ],
            ],

            // 4. Pahadi Bhatt (White)
            'Pahadi Bhatt (White)' => [
                [
                    'name' => 'Pushpa Pandey',
                    'email' => 'reviews.pushpa.pandey@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Perfect for traditional Bhatt ki Churkani!',
                    'body' => 'Made Bhatt ki dal with rice flour paste and garlic tadka just like my mother used to make in Nainital. The beans are fresh and crackle nicely when dry roasted. Full of protein and warmth for winter months.',
                    'days_ago' => 50,
                ],
                [
                    'name' => 'Anand Singh Kanyal',
                    'email' => 'reviews.anand.singh.kanyal@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'High protein and very clean grains',
                    'body' => 'Grains are clean and sorted, hardly found any debris. White bhatt is rare in metro cities so I was glad to find it here. Very nutritious and easy on digestion.',
                    'days_ago' => 25,
                ],
                [
                    'name' => 'Deepa Nautiyal',
                    'email' => 'reviews.deepa.nautiyal@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Made delicious Dubke',
                    'body' => 'Soaked overnight, ground them coarsely with green chillies, and cooked in lohe ki kadhai. The taste was 100% authentic Garhwali flavor. Will definitely order the 2kg pack next time.',
                    'days_ago' => 11,
                ],
                [
                    'name' => 'Saurabh Khantwal',
                    'email' => 'reviews.saurabh.khantwal@devbhoominaturals.local',
                    'rating' => 4,
                    'title' => 'Fresh harvest quality',
                    'body' => 'Genuine white soybean from high hills. Very rich in taste. Takes about 4-5 whistles after a good soak. Healthy alternative to processed soya chunks.',
                    'days_ago' => 3,
                ],
            ],

            // 5. Ragi Flour (madua)
            'Ragi Flour (madua)' => [
                [
                    'name' => 'Sunita Chauhan',
                    'email' => 'reviews.sunita.chauhan@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Soft mandua rotis without tearing!',
                    'body' => 'Freshly milled aroma immediately when you open the packet. Usually ragi flour from supermarket is bitter and hard to roll, but this one is finely ground and fresh, so rotis stayed soft even after hours.',
                    'days_ago' => 48,
                ],
                [
                    'name' => 'Arvind Semwal',
                    'email' => 'reviews.arvind.semwal@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Pure Mandua atta from Uttarakhand hills',
                    'body' => 'Nothing beats hot Mandua ki roti with homemade ghee, til ki chutney, and hot dal in winter. Absolutely no mixing of wheat or preservatives. You can feel the purity.',
                    'days_ago' => 22,
                ],
                [
                    'name' => 'Priya Kulkarni',
                    'email' => 'reviews.priya.kulkarni@devbhoominaturals.local',
                    'rating' => 5,
                    'title' => 'Excellent for ragi malt & chilla',
                    'body' => 'I make morning porridge and dosas with this for my toddler. Very rich earthy flavor and digests easily. Quality is noticeably better than mass-market brands.',
                    'days_ago' => 12,
                ],
                [
                    'name' => 'Hemant Goswami',
                    'email' => 'reviews.hemant.goswami@devbhoominaturals.local',
                    'rating' => 4,
                    'title' => 'Very healthy, authentic rustic texture',
                    'body' => 'Good fresh batch. Has the natural slight coarse texture required for traditional koda/mandua bread. Tastes delicious with a dollop of butter and jaggery.',
                    'days_ago' => 2,
                ],
            ],
        ];

        foreach ($specificReviews as $productName => $reviews) {
            $product = Product::query()
                ->where('name', 'LIKE', "%{$productName}%")
                ->first();

            if (!$product) {
                continue;
            }

            foreach ($reviews as $rev) {
                $user = User::query()->firstOrCreate(
                    ['email' => $rev['email']],
                    [
                        'name' => $rev['name'],
                        'password' => Hash::make(Str::random(24)),
                        'role' => User::ROLE_USER,
                        'account_status' => User::ACCOUNT_ACTIVE,
                        'email_verified_at' => now(),
                    ]
                );

                // Update role in case user existed with wrong role
                if ($user->role !== User::ROLE_USER) {
                    $user->update(['role' => User::ROLE_USER]);
                }

                $createdAt = now()->subDays($rev['days_ago'])->subHours(rand(1, 10));

                $review = Review::query()->updateOrCreate(
                    [
                        'product_id' => $product->id,
                        'user_id' => $user->id,
                    ],
                    [
                        'rating' => $rev['rating'],
                        'title' => $rev['title'],
                        'body' => $rev['body'],
                        'is_approved' => true,
                    ]
                );

                DB::table('reviews')->where('id', $review->id)->update([
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
            }

            $this->refreshProductRating($product);
        }
    }

    private function refreshProductRating(Product $product): void
    {
        $stats = Review::query()
            ->where('product_id', $product->id)
            ->where('is_approved', true)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as total')
            ->first();

        $product->update([
            'rating_avg' => round((float) ($stats->avg_rating ?? 0), 2),
            'rating_count' => (int) ($stats->total ?? 0),
        ]);
    }
}
