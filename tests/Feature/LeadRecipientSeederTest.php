<?php

use App\Models\SiteSetting;
use Database\Seeders\LeadRecipientSeeder;

beforeEach(fn () => seedSite());

it('puts the test address in an empty recipient list, and never replaces what the admin entered', function () {
    expect(SiteSetting::current()->usesFallbackRecipient())->toBeTrue();

    $this->seed(LeadRecipientSeeder::class);
    expect(SiteSetting::current()->contactRecipients())->toBe(['mariorio290@gmail.com']);

    SiteSetting::current()->update(['contact_recipients' => ['sales@jbm.test', 'boss@jbm.test']]);
    $this->seed(LeadRecipientSeeder::class);
    expect(SiteSetting::current()->contactRecipients())->toBe(['sales@jbm.test', 'boss@jbm.test']);
});
