<?php

use App\Filament\Pages\ManageSiteSettings;
use App\Http\Controllers\ContactController;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\GoogleSheet;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

const SHEET_URL = 'https://script.google.com/macros/s/AKfycbTEST/exec';

beforeEach(function () {
    seedSite();
    RateLimiter::clear('contact');
    config(['services.google_sheets.webhook_url' => SHEET_URL, 'services.google_sheets.secret' => 's3cret-value', 'services.google_sheets.view_url' => null]);
});

function sheetLead(array $extra = []): ContactMessage
{
    return ContactMessage::query()->create([
        'name' => 'Ann Buyer', 'email' => 'ann@buyer.test', 'company' => 'Buyer Ltd', 'country' => 'Japan',
        'product_title' => 'Grouper', 'message' => 'Please quote 2 tons per month.', 'locale' => 'en', 'ip' => '203.0.113.9', 'user_agent' => 'SecretBrowser/1.0', ...$extra,
    ]);
}

it('sends the lead to the sheet with the secret and the columns in the Excel order, never the IP or the browser', function () {
    Http::fake([SHEET_URL => Http::response(['ok' => true])]);
    $lead = sheetLead(['volume' => '5 tons']);

    expect(GoogleSheet::sync($lead))->toBeTrue()->and($lead->fresh()->sheet_synced_at)->not->toBeNull();

    Http::assertSent(function (Request $request) use ($lead): bool {
        $body = $request->data();

        return $request->url() === SHEET_URL && $body['secret'] === 's3cret-value' && $body['action'] === 'append'
            && $body['id'] === $lead->id && $body['no'] === 1 && $body['name'] === 'Ann Buyer' && $body['volume'] === '5 tons'
            && $body['headers'][0] === 'No' && $body['headers'][1] === 'ID' && $body['values'][0] === 1 && $body['values'][1] === $lead->id
            && ! str_contains(json_encode($body), '203.0.113.9') && ! str_contains(json_encode($body), 'SecretBrowser');
    });
});

it('counts a call as done only when the script answers {"ok":true}', function (callable $fake) {
    Http::fake([SHEET_URL => $fake]);
    $lead = sheetLead();

    expect(GoogleSheet::sync($lead))->toBeFalse()->and($lead->fresh()->sheet_synced_at)->toBeNull();
})->with([
    'the Google sign-in page' => [fn () => Http::response('<!DOCTYPE html><html><title>Sign in</title></html>', 200, ['Content-Type' => 'text/html'])],
    'a script error' => [fn () => Http::response(['ok' => false, 'error' => 'bad secret'])],
    'ok as text' => [fn () => Http::response(['ok' => 'true'])],
    'a server error' => [fn () => Http::response(['ok' => true], 500)],
    'an empty answer' => [fn () => Http::response('')],
]);

it('never throws when Google cannot be reached, and logs no secret, address or lead text', function () {
    Http::fake([SHEET_URL => fn () => throw new ConnectionException('cURL error 28: timed out for '.SHEET_URL.' secret s3cret-value')]);
    $lines = [];
    Log::shouldReceive('channel')->with('security')->andReturnSelf();
    Log::shouldReceive('info')->andReturnUsing(function (string $event, array $context = []) use (&$lines): void {
        $lines[] = $event.' '.json_encode($context);
    });
    $lead = sheetLead();

    expect(GoogleSheet::sync($lead))->toBeFalse()->and($lead->fresh()->sheet_synced_at)->toBeNull();

    $text = implode("\n", $lines);
    expect($text)->toContain('sheet.failed')->toContain((string) $lead->id)->toContain('ConnectionException')
        ->not->toContain('s3cret-value')->not->toContain('script.google.com')->not->toContain('Ann Buyer')->not->toContain('quote 2 tons');
});

it('does nothing while the webhook address is empty', function () {
    config(['services.google_sheets.webhook_url' => '']);
    Http::fake();
    $lead = sheetLead();

    expect(GoogleSheet::enabled())->toBeFalse()->and(GoogleSheet::sync($lead))->toBeFalse()->and(GoogleSheet::revoke('x@jbm.test'))->toBeFalse();
    Http::assertNothingSent();
    $this->artisan('leads:sync-sheet')->assertSuccessful();
    Http::assertNothingSent();
});

it('writes the sheet after the email, also when the email fails', function () {
    Http::fake([SHEET_URL => Http::response(['ok' => true])]);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    $lead = sheetLead();

    ContactController::notify($lead);

    expect($lead->fresh()->email_failed)->toBeTrue()->and($lead->fresh()->sheet_synced_at)->not->toBeNull();
    Http::assertSentCount(1);
});

it('sends the leads the sheet does not have, oldest first, and leaves the failed ones for the next run', function () {
    $a = sheetLead(['name' => 'First']);
    $b = sheetLead(['name' => 'Second']);
    $c = sheetLead(['name' => 'Third']);
    $a->forceFill(['sheet_synced_at' => now()])->save();   // already there
    $order = [];
    Http::fake([SHEET_URL => function (Request $request) use (&$order) {
        $order[] = $request['name'];

        return Http::response(['ok' => $request['name'] !== 'Second']);   // the sheet refuses the second one
    }]);

    Artisan::call('leads:sync-sheet');

    expect($order)->toBe(['Second', 'Third'])
        ->and($b->fresh()->sheet_synced_at)->toBeNull()
        ->and($c->fresh()->sheet_synced_at)->not->toBeNull();

    // next run, now that the sheet accepts everything: the limit is respected and the oldest goes first
    $accepted = [];
    Http::swap(new Factory);
    Http::fake([SHEET_URL => function (Request $request) use (&$accepted) {
        $accepted[] = $request['name'];

        return Http::response(['ok' => true]);
    }]);
    sheetLead(['name' => 'Fourth']);
    Artisan::call('leads:sync-sheet', ['--limit' => 1]);
    expect($accepted)->toBe(['Second'])->and($b->fresh()->sheet_synced_at)->not->toBeNull();
});

it('is scheduled every 15 minutes without overlapping', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e): bool => str_contains((string) $e->command, 'leads:sync-sheet'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('*/15 * * * *')->and($event->withoutOverlapping)->toBeTrue();
});

it('asks the script to take an address off the Share list, and counts it done only when it did', function () {
    Http::fake([SHEET_URL => Http::response(['ok' => true, 'revoked' => true])]);
    expect(GoogleSheet::revoke('fired@jbm.test'))->toBeTrue();
    Http::assertSent(fn (Request $r): bool => $r['action'] === 'revoke' && $r['email'] === 'fired@jbm.test' && $r['secret'] === 's3cret-value');

    Http::swap(new Factory);
    Http::fake([SHEET_URL => Http::response(['ok' => true])]);   // answered, but did not say it revoked anything
    expect(GoogleSheet::revoke('fired@jbm.test'))->toBeFalse();
});

it('revokes the sheet access of an address removed from the recipients in the admin, and tells the admin when it could not', function () {
    SiteSetting::current()->update(['contact_recipients' => ['keep@jbm.test', 'fired@jbm.test', 'Gone@JBM.test']]);
    $this->actingAs(User::query()->forceCreate(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'x', 'is_admin' => true]));
    Http::fake([SHEET_URL => fn (Request $r) => Http::response(['ok' => true, 'revoked' => $r['email'] !== 'gone@jbm.test'])]);

    Livewire::test(ManageSiteSettings::class)
        ->fillForm(['contact_recipients' => "keep@jbm.test\nnew@jbm.test"])
        ->call('save');

    // read once (assertNotified empties the queue each time it looks)
    $bell = new Notifications;
    $bell->mount();
    $notes = $bell->notifications->mapWithKeys(fn (Notification $n): array => [$n->getTitle() => $n]);
    expect($notes->keys()->all())->toContain('Pengaturan disimpan', 'Akses Google Sheet dicabut', 'Akses Google Sheet belum dicabut')
        ->and($notes['Akses Google Sheet dicabut']->getStatus())->toBe('success')
        ->and($notes['Akses Google Sheet dicabut']->getBody())->toContain('fired@jbm.test')
        ->and($notes['Akses Google Sheet belum dicabut']->getStatus())->toBe('warning')
        ->and($notes['Akses Google Sheet belum dicabut']->getDuration())->toBe('persistent')
        ->and($notes['Akses Google Sheet belum dicabut']->getBody())->toContain('gone@jbm.test');

    expect(SiteSetting::current()->contact_recipients)->toBe(['keep@jbm.test', 'new@jbm.test']);   // saved whatever Google said
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r): bool => $r['action'] === 'revoke' && $r['email'] === 'fired@jbm.test');
    Http::assertSent(fn (Request $r): bool => $r['action'] === 'revoke' && $r['email'] === 'gone@jbm.test');   // compared without case
});

it('does not ask Google to revoke anything when nobody was removed, or the sheet is off', function () {
    SiteSetting::current()->update(['contact_recipients' => ['keep@jbm.test']]);
    $this->actingAs(User::query()->forceCreate(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'x', 'is_admin' => true]));
    Http::fake();

    Livewire::test(ManageSiteSettings::class)->fillForm(['contact_recipients' => "keep@jbm.test\nmore@jbm.test"])->call('save');
    Http::assertNothingSent();

    config(['services.google_sheets.webhook_url' => '']);
    Livewire::test(ManageSiteSettings::class)->fillForm(['contact_recipients' => 'other@jbm.test'])->call('save');
    Http::assertNothingSent();
});

it('shows the Open Google Sheet button only for a Google Sheets address', function (?string $url, bool $shown) {
    config(['services.google_sheets.view_url' => $url]);
    $html = (new ContactMessageReceived(sheetLead()))->render();

    expect(str_contains($html, 'Buka Google Sheet'))->toBe($shown);
    if ($shown) {
        expect($html)->toContain('href="'.$url.'"');
    }
})->with([
    'a sheet' => ['https://docs.google.com/spreadsheets/d/1AbC-dEf_123/edit#gid=0', true],
    'a sheet with a query' => ['https://docs.google.com/spreadsheets/d/1AbC/edit?usp=sharing', true],
    'another site' => ['https://evil.test/spreadsheets/d/1', false],
    'a look-alike host' => ['https://docs.google.com.evil.test/spreadsheets/d/1', false],
    'plain http' => ['http://docs.google.com/spreadsheets/d/1', false],
    'a script address' => ['javascript:alert(1)', false],
    'a Google Doc, not a sheet' => ['https://docs.google.com/document/d/1/edit', false],
    'not set' => [null, false],
]);
