<?php

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\Leader;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SiteSetting;
use App\Models\Species;
use App\Models\TimelineItem;
use Database\Seeders\CommoditySeeder;
use Database\Seeders\CompanyProfileSeeder;
use Database\Seeders\RetireSampleCatalogSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => seedSite());

it('lists the brochure products in their groups, first on the page', function () {
    $groups = ProductCategory::query()->active()->ordered()->take(5)->pluck('slug')->all();

    expect($groups)->toBe(['lobsters-crabs', 'shrimp', 'cephalopods-eel', 'coral-fish', 'tuna']);

    foreach (['Lobster', 'Slipper Lobster', 'Mud Crab', 'White Vannamei Shrimp', 'Octopus', 'Cuttlefish', 'Squid', 'Eel', 'Red Snapper (IQF)', 'White Snapper', 'King Snapper', 'Grouper', 'Emperor', 'Sweetlip', 'Parrotfish', 'Yellowfin Tuna (Fresh)', 'Skipjack Tuna (Fresh)'] as $name) {
        $product = Product::query()->get()->first(fn (Product $p): bool => $p->translation('name', 'en') === $name);

        expect($product)->not->toBeNull($name)->and($product->is_sample)->toBeFalse();
        $this->get('/products/'.$product->slug)->assertOk()->assertSee($name)->assertSee('1 FCL (20 ft container)');
    }

    $this->get('/products')->assertOk()->assertSee('Mud Crab')->assertSee('Parrotfish');
});

it('carries the brochure specifications, in both languages', function () {
    $this->get('/products/lobster')->assertOk()->assertSee('Panulirus polyphagus')->assertSee('Head On Shell On (HOSO)')->assertSee('Peeled Undeveined/Deveined Tail-Off')->assertSee('80% or 90% deglazed');
    $this->get('/products/skipjack-tuna-fresh')->assertOk()->assertSee('2U-4U (whole round)')->assertSee('Fillet Boneless Skinless');
    $this->get('/products/white-vannamei')->assertOk()->assertSee('6 x 1.8 kg')->assertSee('Penaeus vannamei');
    $this->get('/id/produk/lobster')->assertOk()->assertSee('Jenis olahan')->assertSee('Pesanan minimum');
});

it('does not offer live seafood or the other shrimps', function () {
    $everything = strtolower(Product::query()->get()->map(fn (Product $p): string => json_encode([$p->name, $p->description, $p->content, $p->specs]))->implode(' '));

    // the brochure's "Live" option of eel and mud crab is not listed: both are frozen products only
    foreach (['mud-crab', 'eel'] as $slug) {
        $product = Product::query()->where('slug', $slug)->firstOrFail();

        expect(strtolower((string) json_encode($product->specs)))->not->toContain('live')->and(strtolower((string) json_encode($product->content)))->not->toContain('live');
    }

    expect(Product::query()->where('category_id', ProductCategory::query()->where('slug', 'shrimp')->value('id'))->count())->toBe(1)
        ->and($everything)->not->toContain('black tiger')->and($everything)->not->toContain('seacaught');
});

it('is safe to run the commodity and profile seeders again, and keeps what was edited in the admin', function () {
    Product::query()->where('slug', 'grouper')->firstOrFail()->update(['specs' => [['label' => ['en' => 'Edited', 'id' => 'Diubah'], 'value' => ['en' => 'in the admin', 'id' => 'di admin']]]]);
    $count = Product::count();

    $this->seed(CommoditySeeder::class);
    $this->seed(CompanyProfileSeeder::class);

    expect(Product::count())->toBe($count)
        ->and(Product::query()->where('slug', 'grouper')->firstOrFail()->specs[0]['label']['en'])->toBe('Edited');
});

it('shows the real leadership, history and contact person', function () {
    expect(Leader::query()->pluck('name')->all())->toBe(['Robert Bunardi', 'Herwin Trisaputra'])
        ->and(TimelineItem::query()->orderBy('sort_order')->get()->map(fn (TimelineItem $t): string => $t->translation('year_label', 'en'))->all())->toBe(['2018', '2023', '2026']);

    $this->get('/company')->assertOk()->assertSee('Robert Bunardi')->assertSee('Chairman')->assertSee('Director of Operation')->assertSee('Where It Began')->assertSee('Beyond the Crab');
    $this->get('/')->assertOk()->assertSee('Herwin Trisaputra')->assertSee('+62 878-8822-3095');
    $this->get('/')->assertSee('wa.me/628788822309', false);
});

it('asks for the fish by Latin or English name when the choice is "Other / multiple"', function () {
    $this->get('/')->assertOk()->assertSee('id="f-product-other"', false)->assertSee('Fish you are looking for (any name: Latin, English or local)')->assertSee('Custom order notes');
    $this->get('/id')->assertOk()->assertSee('Ikan yang Anda cari (nama apa pun: Latin, Inggris, atau lokal)')->assertSee('Catatan pesanan custom');

    Mail::fake();
    $post = fn (array $extra) => $this->postJson('/contact', ['name' => 'Ann Buyer', 'company' => 'Buyer Co', 'email' => 'ann@buyer.test', 'country' => 'Japan', 'message' => 'Please quote 2 tons per month.', ...$extra]);

    $post(['product' => 'Other / multiple', 'product_other' => 'Plectropomus leopardus (Coral Trout)'])->assertOk();
    $lead = ContactMessage::query()->latest('id')->firstOrFail();

    expect($lead->product_other)->toBe('Plectropomus leopardus (Coral Trout)')->and($lead->product_title)->toBe('Other / multiple');

    // a listed product keeps no stray text from a hidden field
    $post(['product' => 'Grouper', 'product_other' => 'ignored'])->assertOk();
    expect(ContactMessage::query()->latest('id')->firstOrFail()->product_other)->toBeNull();

    $post(['product' => 'Other / multiple', 'product_other' => str_repeat('x', 200)])->assertStatus(422);

    $html = (new ContactMessageReceived($lead))->render();
    expect($html)->toContain('Plectropomus leopardus (Coral Trout)');
});

it('lets the admin change the contact person', function () {
    expect(SiteSetting::current()->contact_person)->toBe('Herwin Trisaputra');

    SiteSetting::query()->update(['contact_person' => 'Someone Else']);
    SiteSetting::current()->touch();
    $this->seed(CompanyProfileSeeder::class);

    expect(SiteSetting::current()->fresh()->contact_person)->toBe('Someone Else');
    $this->get('/')->assertSee('Someone Else');
});

it('gives every brochure product a credited reference photo', function () {
    foreach (Product::query()->where('is_sample', false)->get() as $product) {
        expect($product->image_url)->not->toBeNull($product->slug)
            ->and($product->image_credit)->toContain('/')
            ->and($product->image_is_reference)->toBeTrue();
    }
});

it('takes the demo catalogue off the site once the real products are in, and only then', function () {
    $this->seed(RetireSampleCatalogSeeder::class);

    expect(Product::count())->toBe(17)
        ->and(Product::query()->where('is_sample', true)->count())->toBe(0)
        ->and(ProductCategory::query()->active()->ordered()->pluck('slug')->all())->toBe(['lobsters-crabs', 'shrimp', 'cephalopods-eel', 'coral-fish', 'tuna'])
        ->and(Product::query()->where('is_featured', true)->count())->toBe(6);

    // the species of two real products stay, without the demo sashimi text
    $yellowfin = Species::query()->where('slug', 'yellowfin-tuna')->firstOrFail();
    expect($yellowfin->cuts()->count())->toBe(0)->and($yellowfin->is_sample)->toBeFalse();

    $this->get('/products')->assertOk()->assertSee('Mud Crab')->assertDontSee('Atlantic Salmon')->assertDontSee('Hamachi');
    $this->get('/products/tuna/yellowfin-tuna')->assertOk();
    $this->get('/products?view=compact')->assertOk()->assertSee('prow-name', false);

    // run again: nothing changes
    $this->seed(RetireSampleCatalogSeeder::class);
    expect(Product::count())->toBe(17);
});

it('leaves the demo catalogue alone when there are no real products yet', function () {
    Product::query()->where('is_sample', false)->get()->each->delete();
    $before = Product::count();

    $this->seed(RetireSampleCatalogSeeder::class);

    expect(Product::count())->toBe($before);
});

it('writes the office address formally, replaces only the sample address, and keeps one typed in the admin', function () {
    expect(SiteSetting::current()->address)->toBe("Muara Baru, Penjaringan\nJakarta Utara 14440\nDKI Jakarta, Indonesia");
    $this->get('/')->assertOk()->assertSee('Muara Baru, Penjaringan', false)->assertSee('Jakarta Utara 14440', false)->assertDontSee('Jl. Perikanan Raya');
    $this->get('/llms.txt')->assertSee('Muara Baru, Penjaringan Jakarta Utara 14440 DKI Jakarta, Indonesia', false);

    // an old server still holds the sample address (saved from the admin form, so with CRLF line endings)
    SiteSetting::query()->update(['address' => "Jl. Perikanan Raya No. 10\r\nJakarta Utara 14440, Indonesia"]);
    $this->seed(CompanyProfileSeeder::class);
    expect(SiteSetting::current()->address)->toBe("Muara Baru, Penjaringan\nJakarta Utara 14440\nDKI Jakarta, Indonesia");

    SiteSetting::query()->update(['address' => "Gedung Mina Bahari II Lt. 3\nMuara Baru, Jakarta Utara"]);
    $this->seed(CompanyProfileSeeder::class);
    expect(SiteSetting::current()->address)->toBe("Gedung Mina Bahari II Lt. 3\nMuara Baru, Jakarta Utara");
});

it('supplies the tuna fresh, never IQF, and turns an earlier IQF tuna into the fresh one', function () {
    foreach (['yellowfin-tuna-fresh' => 'Yellowfin Tuna (Fresh)', 'skipjack-tuna-fresh' => 'Skipjack Tuna (Fresh)'] as $slug => $name) {
        $tuna = Product::query()->where('slug', $slug)->firstOrFail();

        expect($tuna->translation('name', 'en'))->toBe($name)->and($tuna->freezing_method)->toBe('fresh')
            ->and(json_encode($tuna->specs))->toContain('Fresh (chilled)')->not->toContain('IQF')->not->toContain('Glazing')
            ->and(json_encode($tuna->content))->not->toContain('glazing');
        $this->get('/products/'.$slug)->assertOk()->assertSee('Fresh (chilled)')->assertDontSee('IQF');
    }

    expect(Product::query()->whereIn('slug', ['yellowfin-tuna-iqf', 'skipjack-tuna'])->exists())->toBeFalse();

    // a server seeded before: the IQF rows become the fresh ones, once, on the next deploy
    $old = Product::query()->where('slug', 'yellowfin-tuna-fresh')->firstOrFail();
    $old->update(['slug' => 'yellowfin-tuna-iqf', 'freezing_method' => 'frozen', 'specs' => [['label' => ['en' => 'Freezing method', 'id' => 'Metode pembekuan'], 'value' => ['en' => 'IQF', 'id' => 'IQF']]]]);

    $this->seed(CommoditySeeder::class);

    expect(Product::query()->where('slug', 'yellowfin-tuna-iqf')->exists())->toBeFalse()
        ->and(Product::query()->where('slug', 'yellowfin-tuna-fresh')->count())->toBe(1)
        ->and(Product::query()->where('slug', 'yellowfin-tuna-fresh')->value('id'))->toBe($old->id)
        ->and(Product::query()->where('slug', 'yellowfin-tuna-fresh')->firstOrFail()->freezing_method)->toBe('fresh');
});
