<?php

namespace Database\Seeders;

use App\Models\PageSection;
use App\Models\SiteSetting;
use Illuminate\Database\Seeder;
use Spatie\MediaLibrary\HasMedia;

/**
 * The company's own brand files: the square emblem (used as the logo, no wordmark), the favicon (the emblem alone on a transparent PNG),
 * the share image (og-brand.jpg) and the 60-second film (with its poster), from database/seeders/images
 * (logo-mark.webp, favicon-brand.png, ad-film.mp4).
 *
 * Safe to run again, also in production (deploy.sh does):
 *  - the logo, the favicon and the share image replace the old demo ones only while the file in the admin is still
 *    byte-for-byte the demo file (logo.png, favicon.png, og-image.jpg); one uploaded in the admin is never replaced;
 *  - the earlier seeded wordmark logo (logo-full.webp) is swapped for the emblem; the retired logo-reveal video and
 *    its "brandfilm" home block are removed;
 *  - the emblem and the film are only added where nothing has been uploaded;
 *  - the "adfilm" block (after "chain") is created once (its place is then up to the admin).
 */
class BrandSeeder extends Seeder
{
    /** md5 of earlier versions of the film and its poster this seeder added: replaced by the current files (an upload never is). */
    private const RETIRED_FILMS = ['f68179caa928eab626eece434cb53fb9'];

    private const RETIRED_POSTERS = ['1218ff157df73c7a9982adf00e209b10'];

    /** The demo favicon.png and the earlier favicon-brand.webp (the emblem on white): replaced by the transparent PNG emblem. */
    private const RETIRED_FAVICONS = ['6dd019ed1c83a53cbe18a0a6f7de8bd1', '3ff30767a8ebec92a5e83aaaabfed340'];

    public function run(): void
    {
        $settings = SiteSetting::current();

        $this->replaceDemo($settings, 'logo', 'logo.png', 'logo-mark.webp');
        $this->retireWordmark($settings);
        $this->replaceSeeded($settings, 'favicon', self::RETIRED_FAVICONS, 'favicon-brand.png');
        $this->replaceDemo($settings, 'og_image', 'og-image.jpg', 'og-brand.jpg');
        $this->addIfEmpty($settings, 'logo_icon', 'logo-mark.webp');
        $this->replaceSeeded($settings, 'ad_video_poster', self::RETIRED_POSTERS, 'ad-film-poster.webp');

        // the videos are large: the test suite leaves them out unless a test asks for them (config site.seed_videos)
        if (config('site.seed_videos', true)) {
            $this->replaceSeeded($settings, 'ad_video', self::RETIRED_FILMS, 'ad-film.mp4');
        }

        $this->retireBrandFilm($settings);
        $this->block('adfilm', 'chain');

        $settings->touch();
    }

    private function path(string $file): string
    {
        return database_path("seeders/images/{$file}");
    }

    private function addIfEmpty(HasMedia $model, string $collection, string $file): void
    {
        if ($model->getMedia($collection)->isEmpty() && is_file($this->path($file))) {
            $model->addMedia($this->path($file))->preservingOriginal()->toMediaCollection($collection);
        }
    }

    /** The wordmark logo this seeder used to add is replaced by the emblem; any other logo is left alone. */
    private function retireWordmark(HasMedia $model): void
    {
        $current = $model->getFirstMedia('logo');

        if ($current && $current->file_name === 'logo-full.webp' && is_file($this->path('logo-mark.webp'))) {
            $current->delete();
            $model->addMedia($this->path('logo-mark.webp'))->preservingOriginal()->toMediaCollection('logo');
        }
    }

    /** The logo-reveal video and the home block that played it are gone. */
    private function retireBrandFilm(HasMedia $model): void
    {
        $model->clearMediaCollection('brand_video');
        PageSection::query()->where('key', 'brandfilm')->delete();
    }

    /**
     * Adds the file where nothing is uploaded, or puts it in place of an earlier version this seeder added (by md5);
     * a file uploaded in the admin is kept.
     *
     * @param  list<string>  $retired
     */
    private function replaceSeeded(HasMedia $model, string $collection, array $retired, string $file): void
    {
        $current = $model->getFirstMedia($collection);

        if ($current && ! (is_file($current->getPath()) && in_array(md5_file($current->getPath()), $retired, true))) {
            return;
        }

        if (! is_file($this->path($file)) || ($current && md5_file($current->getPath()) === md5_file($this->path($file)))) {
            return;
        }

        $current?->delete();
        $model->addMedia($this->path($file))->preservingOriginal()->toMediaCollection($collection);
    }

    /** Replaces the media only when it is still the unchanged demo file. */
    private function replaceDemo(HasMedia $model, string $collection, string $demoFile, string $newFile): void
    {
        $current = $model->getFirstMedia($collection);

        if ($current && (! is_file($this->path($demoFile)) || ! is_file($current->getPath()) || md5_file($current->getPath()) !== md5_file($this->path($demoFile)))) {
            return;     // uploaded in the admin: keep it
        }

        if (! is_file($this->path($newFile))) {
            return;
        }

        $current?->delete();
        $model->addMedia($this->path($newFile))->preservingOriginal()->toMediaCollection($collection);
    }

    /** A home block that shows a video: created once, right after the block `$after`; the later blocks move down one place. */
    private function block(string $key, string $after): void
    {
        if (PageSection::query()->where('key', $key)->exists()) {
            return;
        }

        $anchor = PageSection::query()->where('key', $after)->value('sort_order');
        $order = $anchor === null ? ((int) PageSection::query()->where('page', 'home')->max('sort_order')) + 1 : (int) $anchor + 1;

        if ($anchor !== null) {
            PageSection::query()->where('page', 'home')->where('sort_order', '>=', $order)->increment('sort_order');
        }

        (new PageSection(['key' => $key, 'page' => 'home', 'sort_order' => $order, 'is_active' => true]))->save();
    }
}
