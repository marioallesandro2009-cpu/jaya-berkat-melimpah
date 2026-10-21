<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Species;
use Illuminate\Database\Seeder;

/**
 * Takes the demo seafood catalogue (SeafoodCatalogSeeder: salmon, bluefin, hamachi, tai, kanpachi...) off the site once
 * the company's real products are in (CommoditySeeder). Run by deploy.sh, NOT by DatabaseSeeder: a fresh install and the
 * test suite still start with the demo catalogue.
 *
 * Only rows still flagged as samples ("Contoh") go. A product or species saved in the admin (is_sample = false), a
 * category with anything left in it, and the leads that mention a removed product (they keep its name) are untouched.
 * Safe to run again.
 */
class RetireSampleCatalogSeeder extends Seeder
{
    /** The categories of the demo catalogue (the real ones are made by CommoditySeeder). */
    private const SAMPLE_CATEGORIES = ['salmon', 'mackerel', 'snapper', 'yellowtail', 'sea-bream', 'other-sashimi-fish'];

    public function run(): void
    {
        // nothing is removed until the real products are there
        if (! Product::query()->where('is_sample', false)->exists()) {
            return;
        }

        Product::query()->where('is_sample', true)->get()->each->delete();

        // a demo species that a real product still uses (yellowfin, red snapper) stays, without the demo sashimi text and cuts
        foreach (Species::query()->where('is_sample', true)->get() as $species) {
            if (! $species->products()->exists()) {
                $species->delete();

                continue;
            }

            $name = (string) $species->translation('common_name', 'en');
            $species->cuts()->detach();
            $species->update([
                'is_sample' => false,
                'is_sashimi_suitable' => false,
                'sashimi_grade' => 'General Seafood',
                'short_description' => ['en' => "{$name} from Indonesian waters. Specification, size and packaging follow your inquiry.", 'id' => "{$name} dari perairan Indonesia. Spesifikasi, ukuran, dan kemasan mengikuti permintaan Anda."],
            ]);
        }

        ProductCategory::query()->whereIn('slug', self::SAMPLE_CATEGORIES)->doesntHave('products')->doesntHave('species')->get()->each->delete();
    }
}
