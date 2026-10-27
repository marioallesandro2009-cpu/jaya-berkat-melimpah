<?php

use App\Filament\Pages\ManageSiteSettings;
use App\Models\PageSection;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\FrontendData;
use Database\Seeders\BrandSeeder;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    seedSite();
    config(['site.seed_videos' => true]);
    SiteSetting::current()->clearMediaCollection('ad_video');
    $this->seed(BrandSeeder::class);
});

function refreshSite(): void
{
    SiteSetting::current()->touch();
    Cache::flush();
    FrontendData::flush();
}

it('uses the emblem as the logo: square, white on dark, with the company name written beside it', function () {
    $settings = SiteSetting::current()->toFrontend();

    expect($settings['logo']['width'])->toBeLessThan($settings['logo']['height'] * 1.8)
        ->and($settings['logoIcon'])->not->toBeNull()
        ->and($settings['favicon'])->not->toBeNull();

    $this->get('/')->assertOk()
        ->assertDontSee('mark--wide', false)
        ->assertSee('class="brand-mark', false);
});

it('keeps a logo uploaded in the admin when the brand seeder runs again', function () {
    $settings = SiteSetting::current();
    $settings->clearMediaCollection('logo');
    $settings->addMedia(database_path('seeders/images/logo-mark.webp'))->preservingOriginal()->usingFileName('my-own-logo.webp')->toMediaCollection('logo');

    $this->seed(BrandSeeder::class);

    expect(SiteSetting::current()->getFirstMedia('logo')->file_name)->toBe('my-own-logo.webp');
});

it('shows the film as a poster only: the video file is not requested until a visitor presses play', function () {
    $html = $this->get('/')->assertOk()->assertSee('id="film"', false)->assertSee('data-adfilm', false)->assertSee('Watch the film')->getContent();

    expect($html)->not->toMatch('/<video[^>]*ad-film/')           // no player, no src: nothing to download
        ->and($html)->not->toMatch('/<source[^>]*ad-film/')
        ->and($html)->toContain('ad-film-poster');
    $this->get('/id')->assertOk()->assertSee('Tonton videonya');
});

it('can switch the film off: no video, or the block turned off in Blok Halaman', function () {
    $this->get('/')->assertSee('id="film"', false);

    PageSection::query()->where('key', 'adfilm')->update(['is_active' => false]);
    refreshSite();
    $this->get('/')->assertOk()->assertDontSee('id="film"', false);

    PageSection::query()->where('key', 'adfilm')->update(['is_active' => true]);
    SiteSetting::current()->clearMediaCollection('ad_video');
    refreshSite();
    $this->get('/')->assertOk()->assertDontSee('id="film"', false);
});

it('retires the logo-reveal video: its block and file are removed and the wordmark logo becomes the emblem', function () {
    PageSection::query()->insert(['key' => 'brandfilm', 'page' => 'home', 'sort_order' => 99, 'is_active' => true]);
    $settings = SiteSetting::current();
    $settings->clearMediaCollection('logo');
    $settings->addMedia(database_path('seeders/images/logo-mark.webp'))->preservingOriginal()->usingFileName('logo-full.webp')->toMediaCollection('logo');

    $this->seed(BrandSeeder::class);

    expect(PageSection::query()->where('key', 'brandfilm')->count())->toBe(0)
        ->and(SiteSetting::current()->getFirstMedia('logo')->file_name)->toBe('logo-mark.webp');
});

it('places the film block once, in order, and a second seeder run adds nothing', function () {
    $this->seed(BrandSeeder::class);

    expect(PageSection::query()->where('key', 'adfilm')->count())->toBe(1);

    $order = PageSection::query()->where('page', 'home')->orderBy('sort_order')->pluck('key')->all();
    expect(array_search('adfilm', $order))->toBe(array_search('chain', $order) + 1);
    expect(PageSection::query()->where('page', 'home')->pluck('sort_order')->unique()->count())->toBe(PageSection::query()->where('page', 'home')->count());
});

it('has upload fields for the logo, the emblem and the film in the admin', function () {
    $this->actingAs(User::query()->forceCreate(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'x', 'is_admin' => true]));

    Livewire::test(ManageSiteSettings::class)
        ->assertFormFieldExists('logo')
        ->assertFormFieldExists('logo_icon')
        ->assertFormFieldExists('ad_video')
        ->assertFormFieldExists('ad_video_poster');
});
