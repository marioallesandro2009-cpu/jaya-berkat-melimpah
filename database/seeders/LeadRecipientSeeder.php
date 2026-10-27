<?php

namespace Database\Seeders;

use App\Models\SiteSetting;
use App\Support\FrontendData;
use Illuminate\Database\Seeder;

/**
 * The address that receives the lead notifications (and the Excel file) while the form is being tested.
 *
 * Run by deploy.sh, safe to run again: it only fills the list when it is EMPTY, so it never replaces addresses the
 * admin has entered (Pengaturan Situs > Kontak > Penerima notifikasi leads). Not part of DatabaseSeeder, so the test
 * suite keeps the company email as the fallback. Once the real addresses are entered in the admin, remove the
 * "LeadRecipientSeeder" step from deploy.sh.
 */
class LeadRecipientSeeder extends Seeder
{
    public const TEST_RECIPIENT = 'mariorio290@gmail.com';

    public function run(): void
    {
        $settings = SiteSetting::current();

        if (! $settings->usesFallbackRecipient()) {
            return;
        }

        $settings->update(['contact_recipients' => [self::TEST_RECIPIENT]]);
        FrontendData::flush();
    }
}
