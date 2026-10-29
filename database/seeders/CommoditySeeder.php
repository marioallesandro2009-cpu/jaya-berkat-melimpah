<?php

namespace Database\Seeders;

use App\Models\Contracts\HasTranslatableFields;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SiteSetting;
use App\Models\Species;
use Database\Seeders\Concerns\SeedsImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The company's real product list, from the brochure "Indonesian Marine Commodities": lobsters and crabs,
 * one shrimp (White Vannamei only), cephalopods and eel, coral fish and tuna.
 *
 * Left out on purpose: live seafood (the company no longer supplies it: the brochure's "Live" option for eel and
 * mud crab is not listed) and the other shrimps of the brochure (Black Tiger, Seacaught White / Flower).
 *
 * Every specification below is copied from the brochure slide of that product: process types, freezing method,
 * sizes, count type, glazing, MOQ. Nothing else is claimed: no shelf life, storage temperature, grade, packing
 * weight (except the shrimp's 6 x 1.8 kg) or certification. Photos are not included (the slides use cut-outs
 * on a blue background): upload the company's own in the admin (Produk).
 *
 * Safe to run again, also in production (deploy.sh does): rows are matched by slug and only created when missing;
 * a product that still looks untouched (no specification yet) gets the brochure data; nothing an admin has
 * edited is overwritten. Rows are not flagged as samples ("Contoh"): they are real.
 */
class CommoditySeeder extends Seeder
{
    use SeedsImages;

    /** product slug => key in data/catalog-images.json (photos from Wikimedia Commons: see docs/image-credits.md). */
    private const PHOTOS = [
        'lobster' => 'p-lobster', 'slipper-lobster' => 'p-slipper-lobster', 'mud-crab' => 'p-mud-crab', 'white-vannamei' => 'p-white-vannamei',
        'octopus' => 'p-octopus', 'cuttlefish' => 'p-cuttlefish', 'squid' => 'p-squid', 'eel' => 'p-eel',
        'red-snapper-iqf' => 'sp-red-snapper', 'white-snapper' => 'p-white-snapper', 'king-snapper' => 'p-king-snapper', 'grouper' => 'p-grouper',
        'emperor' => 'p-emperor', 'sweetlip' => 'p-sweetlip', 'parrotfish' => 'p-parrotfish',
        'yellowfin-tuna-fresh' => 'sp-yellowfin-tuna', 'skipjack-tuna-fresh' => 'p-skipjack-tuna',
    ];

    /** The ones the showcase view opens with. */
    private const FEATURED = ['lobster', 'mud-crab', 'white-vannamei', 'octopus', 'grouper', 'yellowfin-tuna-fresh'];

    /** @var array<string, array<string, mixed>> */
    private array $images = [];

    private const MOQ = ['1 FCL (20 ft container)', '1 FCL (kontainer 20 ft)'];

    private const PACKAGING = [
        'Eco-friendly, food-grade vacuum plastic bag. Size, packing, count type and glazing follow the specific inquiry.',
        'Kantong plastik vakum yang ramah lingkungan dan food-grade. Ukuran, kemasan, jenis hitungan, dan glazing mengikuti permintaan.',
    ];

    private const COUNT = ['Real or Frozen', 'Real atau Frozen'];

    private const GLAZING = ['80% or 90% deglazed', '80% atau 90% deglazed'];

    /** English => Indonesian for the terms used in process types and freezing methods. */
    private const TERMS = [
        'Whole Round' => 'Utuh (Whole Round)',
        'Whole Gilled Gutted Scaled' => 'Utuh, tanpa insang, isi perut, dan sisik',
        'Fillet Boneless Skin-On' => 'Fillet tanpa tulang, dengan kulit',
        'Fillet Boneless Skinless' => 'Fillet tanpa tulang, tanpa kulit',
        'Head On Shell On (HOSO)' => 'Dengan kepala dan kulit (HOSO)',
        'Headless Shell On (HLSO)' => 'Tanpa kepala, dengan kulit (HLSO)',
        'Headless Easy Peeled' => 'Tanpa kepala, easy peeled',
        'Peeled Undeveined/Deveined Tail-On' => 'Kupas, usus dibuang atau tidak, ekor tetap (Tail-On)',
        'Peeled Undeveined/Deveined Tail-Off' => 'Kupas, usus dibuang atau tidak, tanpa ekor (Tail-Off)',
        'Half Cut' => 'Potong separuh',
        'Ring' => 'Cincin',
        'Tube' => 'Tabung',
        'Whole Cleaned' => 'Utuh, dibersihkan',
        'Whole Cleaned - Flower type' => 'Utuh, dibersihkan: tipe bunga',
        'Whole Cleaned - Ball type' => 'Utuh, dibersihkan: tipe bola',
        'Frozen' => 'Beku',
        'IQF' => 'IQF (beku individual)',
        'Fresh (chilled)' => 'Segar (chilled)',
        'Block Frozen' => 'Beku blok',
        'IVP (Skin-on Fillet)' => 'IVP (fillet dengan kulit)',
    ];

    private const FISH_PROCESS = ['Whole Round', 'Whole Gilled Gutted Scaled', 'Fillet Boneless Skin-On', 'Fillet Boneless Skinless'];

    private const SHRIMP_PROCESS = ['Head On Shell On (HOSO)', 'Headless Shell On (HLSO)', 'Headless Easy Peeled', 'Peeled Undeveined/Deveined Tail-On', 'Peeled Undeveined/Deveined Tail-Off'];

    private const SIZE_G = ['300 g, 500 g, 1000 g, etc.', '300 g, 500 g, 1000 g, dan seterusnya'];

    /** slug => [name en, name id, description en, description id, colour] */
    private const CATEGORIES = [
        'lobsters-crabs' => ['Lobsters & Crabs', 'Lobster & Kepiting', 'Lobster, slipper lobster and mud crab from Indonesian waters.', 'Lobster, slipper lobster, dan kepiting bakau dari perairan Indonesia.', '#C9553D'],
        'shrimp' => ['Shrimp', 'Udang', 'White vannamei shrimp.', 'Udang vannamei putih.', '#E58A5B'],
        'cephalopods-eel' => ['Cephalopods & Eel', 'Cumi, Sotong, Gurita & Belut', 'Octopus, cuttlefish, squid and eel.', 'Gurita, sotong, cumi-cumi, dan belut.', '#8C7BB8'],
        'coral-fish' => ['Coral Fish', 'Ikan Karang', 'Snapper (red, white, king), grouper, emperor, sweetlip and parrotfish.', 'Kakap (merah, putih, king), kerapu, lencam, kakap batu, dan ikan kakatua.', '#4FA3A5'],
    ];

    /** The order the categories appear in, the first time they are created; the rest keep their relative order after. */
    private const ORDER = ['lobsters-crabs', 'shrimp', 'cephalopods-eel', 'coral-fish', 'tuna'];

    /**
     * Products: slug => [category, species slug (null = the product's own), name, scientific name, processes, freezing, size [en, id]|null, extra rows].
     * A new species is created for each product whose species does not exist yet.
     *
     * @return array<string, array<int, mixed>>
     */
    private function products(): array
    {
        $fish = ['coral-fish', null];

        return [
            'lobster' => ['lobsters-crabs', null, 'Lobster', 'Panulirus polyphagus', ['Head On Shell On (HOSO)', 'Peeled Undeveined/Deveined Tail-On', 'Peeled Undeveined/Deveined Tail-Off'], ['IQF'], self::SIZE_G, []],
            'slipper-lobster' => ['lobsters-crabs', null, 'Slipper Lobster', 'Thenus orientalis', ['Head On Shell On (HOSO)', 'Half Cut'], ['IQF'], self::SIZE_G, []],
            'mud-crab' => ['lobsters-crabs', null, 'Mud Crab', 'Scylla serrata', ['Frozen'], ['IQF', 'Block Frozen'], self::SIZE_G, []],
            'white-vannamei' => ['shrimp', null, 'White Vannamei Shrimp', 'Penaeus vannamei', self::SHRIMP_PROCESS, ['IQF', 'Block Frozen'], ['10/12, 16/20, 31/40, etc.', '10/12, 16/20, 31/40, dan seterusnya'], [
                [['Packing & weight', 'Kemasan & berat'], ['6 x 1.8 kg', '6 x 1,8 kg']],
                [['Head-on shell-on, 1 kg bag', 'Head-on shell-on, kantong 1 kg'], ['Small 31/40 (about 40 pcs per bag); Medium 21/30 (about 30 pcs); Large 16/20 (16-20 pcs)', 'Kecil 31/40 (sekitar 40 ekor per kantong); Sedang 21/30 (sekitar 30 ekor); Besar 16/20 (16-20 ekor)']],
            ]],
            'octopus' => ['cephalopods-eel', null, 'Octopus', 'Octopus spp.', ['Whole Cleaned - Flower type', 'Whole Cleaned - Ball type'], ['IQF', 'Block Frozen'], self::SIZE_G, []],
            'cuttlefish' => ['cephalopods-eel', null, 'Cuttlefish', 'Sepia spp.', ['Whole Cleaned - Flower type', 'Whole Cleaned - Ball type'], ['Block Frozen'], self::SIZE_G, []],
            'squid' => ['cephalopods-eel', null, 'Squid', 'Loligo sibogae / Loligo duvauceli', ['Ring', 'Tube', 'Whole Cleaned'], ['IQF'], null, []],
            'eel' => ['cephalopods-eel', null, 'Eel', 'Anguilliformes', ['Frozen'], ['IVP (Skin-on Fillet)'], ['100 g and up (frozen)', '100 g ke atas (beku)'], []],
            'red-snapper-iqf' => ['coral-fish', 'red-snapper', 'Red Snapper (IQF)', 'Lutjanidae', self::FISH_PROCESS, ['IQF'], ['100 g and up', '100 g ke atas'], []],
            'white-snapper' => [...$fish, 'White Snapper', 'Lutjanidae', self::FISH_PROCESS, ['IQF'], ['100 g and up', '100 g ke atas'], []],
            'king-snapper' => [...$fish, 'King Snapper', 'Lutjanidae', self::FISH_PROCESS, ['IQF'], ['100 g and up', '100 g ke atas'], []],
            'grouper' => [...$fish, 'Grouper', 'Epinephelinae', self::FISH_PROCESS, ['IQF'], ['100 g and up', '100 g ke atas'], []],
            'emperor' => [...$fish, 'Emperor', 'Lethrinidae', self::FISH_PROCESS, ['IQF'], ['100 g and up', '100 g ke atas'], []],
            'sweetlip' => [...$fish, 'Sweetlip', 'Haemulidae', self::FISH_PROCESS, ['IQF'], ['100 g and up', '100 g ke atas'], []],
            'parrotfish' => [...$fish, 'Parrotfish', 'Scaridae', self::FISH_PROCESS, ['IQF'], ['100 g and up', '100 g ke atas'], []],
            'yellowfin-tuna-fresh' => ['tuna', 'yellowfin-tuna', 'Yellowfin Tuna (Fresh)', 'Thunnus albacares', self::FISH_PROCESS, ['Fresh (chilled)'], ['20U-40U (whole round)', '20U-40U (utuh)'], [
                [['Loin pack', 'Kemasan loin'], ['1-1.5 kg', '1-1,5 kg']],
                [['Saku / steak', 'Saku / steak'], ['100 g and up', '100 g ke atas']],
            ]],
            'skipjack-tuna-fresh' => ['tuna', 'skipjack-tuna', 'Skipjack Tuna (Fresh)', 'Katsuwonus pelamis', self::FISH_PROCESS, ['Fresh (chilled)'], ['2U-4U (whole round)', '2U-4U (utuh)'], []],
        ];
    }

    public function run(): void
    {
        $this->images = json_decode((string) file_get_contents(database_path('seeders/data/catalog-images.json')), true, 512, JSON_THROW_ON_ERROR);
        $brand = (string) (SiteSetting::query()->value('company_name') ?: 'PT Jaya Berkat Melimpah');
        $createdCategory = false;
        $categories = [];

        foreach (self::CATEGORIES as $slug => [$nameEn, $nameId, $descEn, $descId, $color]) {
            $category = ProductCategory::query()->where('slug', $slug)->first();

            if (! $category) {
                $createdCategory = true;
                $category = ProductCategory::query()->create([
                    'slug' => $slug,
                    'name' => ['en' => $nameEn, 'id' => $nameId],
                    'description' => ['en' => $descEn, 'id' => $descId],
                    'meta_title' => ['en' => "{$nameEn} | {$brand}", 'id' => "{$nameId} | {$brand}"],
                    'meta_description' => ['en' => $descEn, 'id' => $descId],
                    'color' => $color,
                    'sort_order' => 99,
                    'is_active' => true,
                ]);
                $this->reviewed($category, ['name', 'description', 'meta_title', 'meta_description']);
            }

            $categories[$slug] = $category;
        }

        $categories['tuna'] = ProductCategory::query()->where('slug', 'tuna')->first();

        if ($createdCategory) {
            $this->order();
        }

        if (isset($categories['coral-fish'])) {
            $this->moveRedSnapper($categories['coral-fish']);
        }

        $this->retireIqfTuna();

        $i = 0;

        foreach ($this->products() as $slug => [$categorySlug, $speciesSlug, $name, $scientific, $processes, $freezing, $size, $extra]) {
            $category = $categories[$categorySlug] ?? null;
            $i++;

            if (! $category) {
                continue;
            }

            $species = $this->species($speciesSlug ?? $slug, $category, $speciesSlug === null ? $name : null, $scientific, 100 + $i, $brand);
            $product = Product::query()->where('slug', $slug)->first();

            if (! $product || (! $product->is_sample && ! $product->specs)) {
                $product = $this->saveProduct($product, $slug, $category, $species, $name, $scientific, $processes, $freezing, $size, $extra, 100 + $i);
            }

            // a photo is only added where there is none: one uploaded in the admin is never replaced
            if (! $product->is_sample) {
                $this->photo($product, $species, self::PHOTOS[$slug] ?? null);
            }
        }
    }

    /** The tuna was first seeded as IQF; it is supplied fresh. */
    private const FRESH_TUNA = ['yellowfin-tuna-iqf' => 'yellowfin-tuna-fresh', 'skipjack-tuna' => 'skipjack-tuna-fresh'];

    /**
     * Turns the earlier IQF tuna rows into the fresh ones (new slug, specification written again by the loop below).
     * Only a row still carrying the seeded "IQF" is touched: one an admin changed is left alone.
     */
    private function retireIqfTuna(): void
    {
        foreach (self::FRESH_TUNA as $old => $new) {
            $product = Product::query()->where('slug', $old)->first();

            if (! $product || $product->is_sample || Product::query()->where('slug', $new)->exists()) {
                continue;
            }

            $seeded = collect((array) $product->specs)->contains(fn (array $row): bool => ($row['value']['en'] ?? null) === 'IQF');

            if ($seeded) {
                $product->update(['slug' => $new, 'specs' => null]);
            }
        }
    }

    /** The species row of a product: an existing one is kept (and its scientific name filled if empty). */
    private function species(string $slug, ProductCategory $category, ?string $name, string $scientific, int $order, string $brand): Species
    {
        $species = Species::query()->where('slug', $slug)->first();

        if ($species) {
            if ($species->scientific_name === null || $species->scientific_name === '') {
                $species->update(['scientific_name' => $scientific]);
            }

            return $species;
        }

        $descEn = "{$name} from Indonesian waters. Specification, size and packaging follow your inquiry.";
        $descId = "{$name} dari perairan Indonesia. Spesifikasi, ukuran, dan kemasan mengikuti permintaan Anda.";
        $species = Species::query()->create([
            'category_id' => $category->id,
            'slug' => $slug,
            'common_name' => ['en' => $name, 'id' => $name],
            'scientific_name' => $scientific,
            'short_description' => ['en' => $descEn, 'id' => $descId],
            'is_sashimi_suitable' => false,
            'sashimi_grade' => 'General Seafood',
            'meta_title' => ['en' => "{$name} ({$scientific}) | {$brand}", 'id' => "{$name} ({$scientific}) | {$brand}"],
            'meta_description' => ['en' => Str::limit($descEn, 155, ''), 'id' => Str::limit($descId, 155, '')],
            'is_sample' => false,
            'is_active' => true,
            'sort_order' => $order,
        ]);
        $this->reviewed($species, ['common_name', 'short_description', 'meta_title', 'meta_description']);

        return $species;
    }

    private function photo(Product $product, Species $species, ?string $key): void
    {
        if ($key === null || ! isset($this->images[$key])) {
            return;
        }

        $image = $this->images[$key];
        $credit = ['credit' => ['title' => $image['title'], 'author' => $image['author'], 'license' => $image['license'], 'source' => $image['source']]];

        if ($product->getMedia('image')->isEmpty()) {
            $product->update([
                'image_url' => $image['url'],
                'image_credit' => Str::limit("{$image['title']} / {$image['author']} / {$image['license']} / {$image['source']}", 480, ''),
                // the photo shows the species, not this exact specification
                'image_is_reference' => true,
                'image_alt' => ['en' => $product->translation('name', 'en').' (reference photo)', 'id' => $product->translation('name', 'id').' (foto acuan)'],
            ]);
            $this->attachServiceImage($product, 'image', $image['file'], 1600, 1000, $credit);
        }

        if ($species->getMedia('image')->isEmpty()) {
            $species->update(['image_url' => $image['url'], 'image_credit' => Str::limit("{$image['title']} / {$image['author']} / {$image['license']}", 480, '')]);
            $this->attachServiceImage($species, 'image', $image['file'], 1600, 1000, $credit);
        }
    }

    /**
     * @param  list<string>  $processes
     * @param  list<string>  $freezing
     * @param  array{0: string, 1: string}|null  $size
     * @param  list<array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}>  $extra
     */
    private function saveProduct(?Product $product, string $slug, ProductCategory $category, Species $species, string $name, string $scientific, array $processes, array $freezing, ?array $size, array $extra, int $order): Product
    {
        $id = fn (array $terms): string => implode('; ', array_map(fn (string $t): string => self::TERMS[$t] ?? $t, $terms));
        $en = fn (array $terms): string => implode('; ', $terms);
        $brand = (string) (SiteSetting::query()->value('company_name') ?: 'PT Jaya Berkat Melimpah');

        $rows = [
            [['Process types', 'Jenis olahan'], [$en($processes), $id($processes)]],
            [['Freezing method', 'Metode pembekuan'], [$en($freezing), $id($freezing)]],
        ];

        if ($size) {
            $rows[] = [['Size', 'Ukuran'], $size];
        }

        foreach ($extra as $row) {
            $rows[] = $row;
        }

        $fresh = in_array('Fresh (chilled)', $freezing, true);

        $rows[] = [['Count type', 'Jenis hitungan'], self::COUNT];

        // glazing is an ice coat on frozen fish: it does not apply to fresh fish
        if (! $fresh) {
            $rows[] = [['Glazing', 'Glazing'], self::GLAZING];
        }

        $rows[] = [['Minimum order (MOQ)', 'Pesanan minimum (MOQ)'], self::MOQ];
        $rows[] = [['Packaging', 'Kemasan'], self::PACKAGING];

        $specs = array_map(fn (array $r): array => ['label' => ['en' => $r[0][0], 'id' => $r[0][1]], 'value' => ['en' => $r[1][0], 'id' => $r[1][1]]], $rows);

        $introEn = "{$name} ({$scientific}), supplied ".($fresh ? 'fresh (chilled, never frozen)' : 'frozen').". Process types: {$en($processes)}. Minimum order 1 FCL (20 ft container); size, packing, count type".($fresh ? '' : ' and glazing').' follow your inquiry.';
        $introId = "{$name} ({$scientific}), dipasok ".($fresh ? 'segar (chilled, tidak dibekukan)' : 'beku').". Jenis olahan: {$id($processes)}. Pesanan minimum 1 FCL (kontainer 20 ft); ukuran, kemasan, jenis hitungan".($fresh ? ' ' : ', dan glazing ').'mengikuti permintaan Anda.';
        $listEn = '<ul>'.implode('', array_map(fn (string $t): string => '<li>'.e($t).'</li>', $processes)).'</ul>';
        $listId = '<ul>'.implode('', array_map(fn (string $t): string => '<li>'.e(self::TERMS[$t] ?? $t).'</li>', $processes)).'</ul>';
        $freezeEn = $en($freezing);
        $freezeId = $id($freezing);

        $attributes = [
            'category_id' => $category->id,
            'species_id' => $species->id,
            'name' => ['en' => $name, 'id' => $name],
            'slug' => $slug,
            'description' => ['en' => $introEn, 'id' => $introId],
            'intro' => ['en' => $introEn, 'id' => $introId],
            'content' => [
                'en' => "<p>Process types:</p>{$listEn}<p>Freezing method: ".e($freezeEn).'. Packed in an eco-friendly, food-grade vacuum plastic bag. Minimum order 1 FCL (20 ft container). Size, packing, count type (real or frozen)'.($fresh ? '' : ' and glazing (80% or 90% deglazed)').' are agreed per inquiry.</p>',
                'id' => "<p>Jenis olahan:</p>{$listId}<p>Metode pembekuan: ".e($freezeId).'. Dikemas dalam kantong plastik vakum yang ramah lingkungan dan food-grade. Pesanan minimum 1 FCL (kontainer 20 ft). Ukuran, kemasan, jenis hitungan (real atau frozen)'.($fresh ? '' : ', dan glazing (80% atau 90% deglazed)').' disepakati per permintaan.</p>',
            ],
            'image_alt' => ['en' => $name, 'id' => $name],
            'freezing_method' => $fresh ? 'fresh' : 'frozen',
            'temperature' => $fresh ? '0 to 4°C' : null,
            'sashimi_grade' => null,   // a sashimi grading is not part of the brochure
            'origin' => 'Indonesia',
            'packaging' => 'Vacuum plastic bag',
            'specs' => $specs,
            'seo_title' => ['en' => "{$name} | {$brand}", 'id' => "{$name} | {$brand}"],
            'seo_description' => ['en' => Str::limit($introEn, 155, ''), 'id' => Str::limit($introId, 155, '')],
            'detail_status' => Product::PUBLISHED,
            'is_featured' => in_array($slug, self::FEATURED, true),
            'is_sample' => false,
            'is_active' => true,
            'sort_order' => $order,
        ];

        if ($product) {
            $product->update($attributes);
        } else {
            $product = Product::query()->create($attributes);
        }

        $this->reviewed($product, ['name', 'description', 'intro', 'content', 'image_alt', 'seo_title', 'seo_description']);

        return $product;
    }

    /** The Indonesian text is written by hand above: mark it as checked so the site shows it. */
    /** @param  list<string>  $fields */
    private function reviewed(Model&HasTranslatableFields $record, array $fields): void
    {
        $status = (array) $record->getAttribute('translation_status');

        foreach ($fields as $field) {
            $status['id'][$field] = HasTranslatableFields::STATE_REVIEWED;
        }

        $record->setAttribute('translation_status', $status);
        $record->save();
    }

    /** Puts the brochure's groups first (only when they were just created, so a reordering done in the admin is kept). */
    private function order(): void
    {
        $n = 0;

        foreach (self::ORDER as $slug) {
            ProductCategory::query()->where('slug', $slug)->update(['sort_order' => ++$n]);
        }

        foreach (ProductCategory::query()->whereNotIn('slug', self::ORDER)->orderBy('sort_order')->orderBy('id')->get() as $category) {
            $category->update(['sort_order' => ++$n]);
        }
    }

    /** Red snapper is in the brochure's Coral Fish group; its sample species and products follow it there. */
    private function moveRedSnapper(ProductCategory $coralFish): void
    {
        $species = Species::query()->where('slug', 'red-snapper')
            ->where(fn ($query) => $query->whereNull('category_id')->orWhere('category_id', '!=', $coralFish->id))->first();

        if (! $species) {
            return;
        }

        $species->update(['category_id' => $coralFish->id, 'is_sample' => false]);
        Product::query()->where('species_id', $species->id)->update(['category_id' => $coralFish->id]);
    }
}
