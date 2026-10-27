<?php

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Support\FrontendData;
use Database\Seeders\BrandSeeder;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    seedSite();
});

function flushSite(): void
{
    Cache::flush();
    FrontendData::flush();
}

it('gives every inner page the sea header of the home page', function (string $path) {
    $this->get($path)->assertOk()->assertSee('class="page-sea"', false);
})->with(['/products', '/products/lobsters-crabs', '/news', '/photo-credits', '/id/produk']);

it('shows the sea with a fish where a product has no photo yet, never an empty frame', function () {
    $product = Product::query()->where('slug', 'lobster')->firstOrFail();
    $product->clearMediaCollection('image');
    $product->touch();
    flushSite();

    $html = $this->get('/products')->assertOk()->getContent();
    $row = substr($html, strpos($html, 'data-name="'.e($product->translation('name', 'en')).'"'), 1200);

    expect($row)->toContain('class="no-photo"');
});

it('prints a product as a spec sheet: letterhead, print button and contact line', function () {
    $this->get('/products/lobster')->assertOk()
        ->assertSee('data-print', false)
        ->assertSee('Print / save as PDF')
        ->assertSee('print-letterhead', false)
        ->assertSee('print-contact', false);

    $this->get('/id/produk/lobster')->assertOk()->assertSee('Cetak / simpan PDF');
});

it('keeps the sent message in place of the form after a plain (no JavaScript) send', function () {
    $product = Product::query()->firstOrFail();

    $this->followingRedirects()->post('/contact', ['name' => 'Ann', 'email' => 'ann@buyer.test', 'company' => 'Buyer Ltd', 'country' => 'Japan', 'product' => $product->translation('name', 'en'), 'message' => 'Please quote 2 tons per month.'])
        ->assertOk()
        ->assertSee('inquiry reveal is-sent', false)
        ->assertSee('Send another inquiry');

    expect(ContactMessage::query()->count())->toBe(1);
    $this->get('/')->assertSee('id="form-success" tabindex="-1"  hidden', false);
});

it('replaces the old demo share image with the brand one, but never one uploaded in the admin', function () {
    $settings = SiteSetting::current();
    $settings->clearMediaCollection('og_image');
    $settings->addMedia(database_path('seeders/images/og-image.jpg'))->preservingOriginal()->toMediaCollection('og_image');

    $this->seed(BrandSeeder::class);
    expect(SiteSetting::current()->getFirstMedia('og_image')->file_name)->toBe('og-brand.jpg');

    $settings = SiteSetting::current();
    $settings->clearMediaCollection('og_image');
    $settings->addMedia(database_path('seeders/images/og-brand.jpg'))->preservingOriginal()->usingFileName('my-share.jpg')->toMediaCollection('og_image');
    $this->seed(BrandSeeder::class);
    expect(SiteSetting::current()->getFirstMedia('og_image')->file_name)->toBe('my-share.jpg');
});

it('shows the white logo on the error pages without touching the database', function () {
    $this->get('/this-page-does-not-exist')->assertNotFound()
        ->assertSee('/images/brand/logo-white.webp', false)
        ->assertSee('data-code="404"', false);

    expect(public_path('images/brand/logo-white.webp'))->toBeFile();
});

it('puts the logo at the top of the inquiry email', function () {
    $lead = ContactMessage::query()->forceCreate(['name' => 'Ann', 'email' => 'ann@buyer.test', 'company' => 'Buyer Ltd', 'country' => 'Japan', 'locale' => 'en']);

    $html = (new ContactMessageReceived($lead))->render();

    expect($html)->toMatch('/<td class="header"[^>]*>\s*<a[^>]*>\s*<img src="[^"]+\.(png|jpe?g)"/');
});

it('keeps a film uploaded in the admin when the brand seeder runs again', function () {
    config(['site.seed_videos' => true]);
    $settings = SiteSetting::current();
    $settings->clearMediaCollection('ad_video');
    $settings->addMedia(database_path('seeders/images/ad-film.mp4'))->preservingOriginal()->usingFileName('my-film.mp4')->toMediaCollection('ad_video');

    $this->seed(BrandSeeder::class);

    expect(SiteSetting::current()->getFirstMedia('ad_video')->file_name)->toBe('my-film.mp4');

    SiteSetting::current()->clearMediaCollection('ad_video');
    $this->seed(BrandSeeder::class);
    expect(SiteSetting::current()->getFirstMedia('ad_video')->file_name)->toBe('ad-film.mp4');
});

it('uses the emblem alone on a transparent PNG as the favicon, replaces the earlier ones, and keeps an uploaded one', function () {
    $png = database_path('seeders/images/favicon-brand.png');
    $image = imagecreatefrompng($png);

    expect(imagesx($image))->toBe(imagesy($image))
        ->and((imagecolorat($image, 0, 0) >> 24) & 127)->toBe(127);   // the corner is transparent, not white

    $settings = SiteSetting::current();
    $settings->clearMediaCollection('favicon');
    $settings->addMedia(database_path('seeders/images/favicon.png'))->preservingOriginal()->toMediaCollection('favicon');   // the old demo one

    $this->seed(BrandSeeder::class);
    expect(SiteSetting::current()->getFirstMedia('favicon')->file_name)->toBe('favicon-brand.png')
        ->and(SiteSetting::current()->toFrontend()['favicon']['mime'])->toBe('image/png');

    SiteSetting::current()->clearMediaCollection('favicon');
    SiteSetting::current()->addMedia($png)->preservingOriginal()->usingFileName('my-icon.png')->toMediaCollection('favicon');
    $this->seed(BrandSeeder::class);
    expect(SiteSetting::current()->getFirstMedia('favicon')->file_name)->toBe('my-icon.png');
});
