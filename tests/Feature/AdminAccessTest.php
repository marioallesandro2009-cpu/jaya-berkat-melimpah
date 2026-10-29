<?php

use App\Filament\Pages\ManageSiteSettings;
use App\Filament\Resources\ContactMessages\Pages\ListContactMessages;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

const ACCESS_SHEET = 'https://script.google.com/macros/s/AKfycbACCESS/exec';

beforeEach(function () {
    seedSite();
    config(['services.google_sheets.webhook_url' => '', 'services.google_sheets.secret' => 's']);
});

function adminUser(string $email, array $extra = []): User
{
    return User::query()->forceCreate(['name' => ucfirst(strtok($email, '@')), 'email' => $email, 'password' => 'x', 'is_admin' => true, ...$extra]);
}

function accessLead(array $extra = []): ContactMessage
{
    return ContactMessage::query()->create(['name' => 'Ann', 'email' => 'ann@buyer.test', 'message' => 'Please quote.', 'locale' => 'en', ...$extra]);
}

it('opens the panel only to an administrator whose access is not revoked or run out', function () {
    $panel = Filament\Facades\Filament::getPanel('admin');

    expect(adminUser('a@jbm.test')->canAccessPanel($panel))->toBeTrue()
        ->and(adminUser('b@jbm.test', ['access_revoked_at' => now()])->canAccessPanel($panel))->toBeFalse()
        ->and(adminUser('c@jbm.test', ['access_expires_at' => now()->subMinute()])->canAccessPanel($panel))->toBeFalse()
        ->and(adminUser('d@jbm.test', ['access_expires_at' => now()->addDay()])->canAccessPanel($panel))->toBeTrue()
        ->and(adminUser('e@jbm.test', ['is_admin' => false])->canAccessPanel($panel))->toBeFalse();
});

it('revokes from the admin: no panel, no sessions, off the recipient list, off the Sheet, account kept', function () {
    config(['services.google_sheets.webhook_url' => ACCESS_SHEET, 'session.driver' => 'database']);
    Http::fake([ACCESS_SHEET => Http::response(['ok' => true, 'revoked' => true])]);
    $boss = adminUser('boss@jbm.test');
    $gone = adminUser('Gone@JBM.test', ['remember_token' => 'old-token']);
    SiteSetting::current()->update(['contact_recipients' => ['boss@jbm.test', 'gone@jbm.test']]);
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => $gone->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => 'x', 'last_activity' => time()]);
    $this->actingAs($boss);

    Livewire::test(ListUsers::class)->callTableAction('revoke', $gone)->assertHasNoTableActionErrors();

    $gone->refresh();
    expect($gone->access_revoked_at)->not->toBeNull()->and($gone->remember_token)->not->toBe('old-token')
        ->and($gone->canAccessPanel(Filament\Facades\Filament::getPanel('admin')))->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $gone->id)->count())->toBe(0)
        ->and(SiteSetting::current()->contact_recipients)->toBe(['boss@jbm.test'])
        ->and(User::query()->whereKey($gone->id)->exists())->toBeTrue();
    Http::assertSent(fn ($r): bool => $r['action'] === 'revoke' && $r['email'] === 'Gone@JBM.test');

    Livewire::test(ListUsers::class)->callTableAction('restore', $gone);
    expect($gone->fresh()->access_revoked_at)->toBeNull()->and(SiteSetting::current()->contact_recipients)->toBe(['boss@jbm.test']);
});

it('refuses to revoke yourself or the last active administrator', function () {
    $only = adminUser('only@jbm.test');
    $this->actingAs($only);

    Livewire::test(ListUsers::class)->callTableAction('revoke', $only);
    expect($only->fresh()->access_revoked_at)->toBeNull();

    $second = adminUser('second@jbm.test', ['access_revoked_at' => now()]);   // revoked: does not count as someone who can still enter
    $other = adminUser('other@jbm.test');
    Livewire::test(ListUsers::class)->callTableAction('revoke', $other);   // $only is still active, so this one is allowed
    expect($other->fresh()->access_revoked_at)->not->toBeNull();

    expect($second->fresh()->accessStatus())->toBe('revoked')
        ->and(AdminAccess::refusal($only))->not->toBeNull();   // now nobody else can enter
});

it('revokes and restores from the server with admin:revoke', function () {
    $keep = adminUser('keep@jbm.test');
    $gone = adminUser('gone@jbm.test');
    SiteSetting::current()->update(['contact_recipients' => ['gone@jbm.test']]);

    $this->artisan('admin:revoke', ['email' => 'GONE@jbm.test'])->assertSuccessful();
    expect($gone->fresh()->access_revoked_at)->not->toBeNull()->and(SiteSetting::current()->usesFallbackRecipient())->toBeTrue();

    $this->artisan('admin:revoke', ['email' => 'keep@jbm.test'])->assertFailed();   // the last one who can enter
    expect($keep->fresh()->access_revoked_at)->toBeNull();

    $this->artisan('admin:revoke', ['email' => 'nobody@jbm.test'])->assertFailed();
    $this->artisan('admin:revoke', ['email' => 'gone@jbm.test', '--restore' => true])->assertSuccessful();
    expect($gone->fresh()->access_revoked_at)->toBeNull();
});

it('limits access until a date', function () {
    $contractor = adminUser('temp@jbm.test');
    adminUser('boss@jbm.test');
    $this->actingAs(adminUser('admin@jbm.test'));

    Livewire::test(ListUsers::class)->callTableAction('limit', $contractor, ['until' => now('Asia/Jakarta')->addDays(3)->format('Y-m-d H:i:s')]);

    expect($contractor->fresh()->access_expires_at?->isFuture())->toBeTrue()->and($contractor->fresh()->accessStatus())->toBe('limited');
    $this->travel(4)->days();
    expect($contractor->fresh()->accessStatus())->toBe('expired')->and($contractor->fresh()->hasPanelAccess())->toBeFalse();
});

it('clears leads with leads:clear, after confirming, by date, or as a dry run', function () {
    $old = accessLead(['name' => 'Old']);
    $old->forceFill(['created_at' => '2026-09-01 03:00:00'])->save();
    accessLead(['name' => 'New']);

    $this->artisan('leads:clear', ['--before' => 'nonsense'])->assertFailed();
    $this->artisan('leads:clear', ['--dry-run' => true])->expectsOutputToContain('2 pesan')->assertSuccessful();
    expect(ContactMessage::count())->toBe(2);

    $this->artisan('leads:clear', ['--before' => '2026-10-01'])->expectsConfirmation('Hapus 1 pesan (sebelum 2026-10-01) secara permanen?', 'no')->assertSuccessful();
    expect(ContactMessage::count())->toBe(2);

    $this->artisan('leads:clear', ['--before' => '2026-10-01', '--force' => true])->assertSuccessful();
    expect(ContactMessage::query()->pluck('name')->all())->toBe(['New']);

    $this->artisan('leads:clear', ['--force' => true])->assertSuccessful();
    expect(ContactMessage::count())->toBe(0)->and(accessLead()->lead_no)->toBe(1);
});

it('exports the leads of the list to an Excel file', function () {
    accessLead(['name' => 'Ann']);
    accessLead(['name' => 'Bob']);
    $this->actingAs(adminUser('boss@jbm.test'));

    Livewire::test(ListContactMessages::class)->callAction('export')->assertFileDownloaded();
});

it('accepts at most 10 recipient addresses for the leads', function () {
    $this->actingAs(adminUser('boss@jbm.test'));
    $eleven = implode("\n", array_map(fn (int $i): string => "p{$i}@jbm.test", range(1, 11)));
    $ten = implode("\n", array_map(fn (int $i): string => "p{$i}@jbm.test", range(1, 10)));

    Livewire::test(ManageSiteSettings::class)->fillForm(['contact_recipients' => $eleven])->call('save')->assertHasFormErrors(['contact_recipients']);
    Livewire::test(ManageSiteSettings::class)->fillForm(['contact_recipients' => $ten])->call('save')->assertHasNoFormErrors();
    expect(SiteSetting::current()->contact_recipients)->toHaveCount(10);
});
