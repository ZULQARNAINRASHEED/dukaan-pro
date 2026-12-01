<?php

namespace Database\Seeders;

use App\Models\Category;

use App\Models\Shop;

use Illuminate\Database\Seeder;

/**
 * Universal categories that fit almost any shop/business.
 *
 * Run from the backend folder:
 *
 *     php artisan db:seed --class=CategorySeeder
 *
 * Safe to re-run: firstOrCreate() skips any category that already
 * exists for that shop (matched by shop_id + name).
 *
 * NOTE: Old categories already in the database (for example General,
 * Accessories, Equipment, Supplies, Other) are NOT deleted by this
 * seeder, because products may still use them. Move those products
 * to a new category first (Products -> Edit), then delete the old
 * category only when it has no products left.
 *
 */

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Grocery & Food', 'description' => 'Kiryana and daily-use food items.'],
            ['name' => 'Electronics', 'description' => 'Electronic items and gadgets.'],
            ['name' => 'Clothing & Fashion', 'description' => 'Clothes, fashion wear and garments.'],
            ['name' => 'Footwear', 'description' => 'Shoes, sandals and slippers.'],
            ['name' => 'Home & Kitchen', 'description' => 'Home and kitchen household items.'],
            ['name' => 'Beauty & Personal Care', 'description' => 'Cosmetics and personal care products.'],
            ['name' => 'Health & Pharmacy', 'description' => 'Medicines and health care products.'],
            ['name' => 'Mobile & Accessories', 'description' => 'Mobile phones, chargers, covers and accessories.'],
            ['name' => 'Stationery & Office', 'description' => 'Stationery and office supplies.'],
            ['name' => 'Hardware & Tools', 'description' => 'Hardware items and tools.'],
            ['name' => 'Toys & Games', 'description' => 'Toys and games for kids.'],
            ['name' => 'Sports & Fitness', 'description' => 'Sports goods and fitness items.'],
            ['name' => 'Furniture', 'description' => 'Furniture and home furnishing items.'],
            ['name' => 'Other', 'description' => 'All other products.'],
        ];

        foreach (Shop::all() as $shop) {
            foreach ($categories as $category) {
                Category::firstOrCreate(
                    [
                        'shop_id' => $shop->id,
                        'name' => $category['name'],
                    ],
                    [
                        'description' => $category['description'],
                    ]
                );
            }
        }
    }
}
