<?php

namespace App\Console\Commands;

use App\Models\ContactMessage;
use App\Support\GoogleSheet;
use Illuminate\Console\Command;

/**
 * Sends the leads the Google Sheet does not have yet (sheet_synced_at empty), oldest first, so the history keeps the
 * order they came in. Run every 15 minutes by the scheduler (bootstrap/app.php); the script ignores an ID it already
 * has, so a lead sent twice never makes a second row. Does nothing while GOOGLE_SHEETS_WEBHOOK_URL is empty.
 */
class SyncLeadsToSheet extends Command
{
    protected $signature = 'leads:sync-sheet {--limit=50 : How many leads to send at most in one run}';

    protected $description = 'Send the leads that are not in the Google Sheet yet (oldest first)';

    public function handle(): int
    {
        if (! GoogleSheet::enabled()) {
            $this->line('Google Sheet tidak aktif (GOOGLE_SHEETS_WEBHOOK_URL kosong).');

            return self::SUCCESS;
        }

        $sent = 0;
        $failed = 0;

        ContactMessage::query()->whereNull('sheet_synced_at')->orderBy('id')->limit(max((int) $this->option('limit'), 1))->get()
            ->each(function (ContactMessage $lead) use (&$sent, &$failed): void {
                GoogleSheet::sync($lead) ? $sent++ : $failed++;
            });

        $this->info("Terkirim ke Google Sheet: {$sent}, gagal: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
