<?php

namespace App\Console\Commands;

use App\Models\ContactMessage;
use App\Support\SecurityLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Deletes leads by hand, for the test messages sent while setting up (the daily leads:prune does the retention).
 * Without --before every lead goes. It asks first, unless --force is given; --dry-run only counts.
 * The numbering starts again at 1 once all leads are gone: remove the test rows in the Google Sheet too.
 */
class ClearLeads extends Command
{
    protected $signature = 'leads:clear
                            {--before= : Only leads received before this date (YYYY-MM-DD, Jakarta time)}
                            {--dry-run : Only report how many would be deleted}
                            {--force : Do not ask for confirmation}';

    protected $description = 'Delete leads (all, or those before a date), after confirmation';

    public function handle(): int
    {
        $query = ContactMessage::query();
        $before = $this->option('before');

        if ($before !== null) {
            try {
                $limit = Carbon::createFromFormat('!Y-m-d', (string) $before, 'Asia/Jakarta');
            } catch (Throwable) {
                $limit = null;
            }

            if (! $limit instanceof Carbon || $limit->format('Y-m-d') !== $before) {
                $this->error('Tanggal tidak valid. Pakai format YYYY-MM-DD, misalnya --before=2026-11-01.');

                return self::FAILURE;
            }

            $query->where('created_at', '<', $limit->copy()->utc());
        }

        $count = $query->count();
        $scope = $before !== null ? "sebelum {$before}" : 'semua';

        if ($this->option('dry-run')) {
            $this->info("[dry-run] {$count} pesan ({$scope}) akan dihapus.");

            return self::SUCCESS;
        }

        if ($count === 0) {
            $this->info('Tidak ada pesan yang cocok.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Hapus {$count} pesan ({$scope}) secara permanen?", false)) {
            $this->info('Dibatalkan. Tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $query->delete();
        SecurityLog::event('leads.cleared', ['deleted' => $count, 'before' => $before]);

        $this->info("{$count} pesan dihapus.");

        if (! ContactMessage::query()->exists()) {
            $this->line('Nomor urut mulai lagi dari 1. Hapus juga baris uji di Google Sheet.');
        }

        return self::SUCCESS;
    }
}
