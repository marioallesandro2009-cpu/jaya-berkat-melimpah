<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Console\Command;

/**
 * The server-side way to do what "Cabut akses" does in the admin (Akses > Akun Admin): for the day nobody can
 * open the panel, or the one who left was the only other administrator. --restore opens the account again.
 */
class RevokeAdmin extends Command
{
    protected $signature = 'admin:revoke
                            {email : Login email of the administrator}
                            {--restore : Give the access back instead of taking it away}';

    protected $description = 'Revoke (or --restore) the admin panel access of an administrator';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user === null) {
            $this->error("Akun {$email} tidak ditemukan.");

            return self::FAILURE;
        }

        if ($this->option('restore')) {
            AdminAccess::restore($user);
            $this->info("Akses {$email} dipulihkan. Alamatnya tidak otomatis kembali ke daftar penerima leads atau Google Sheet.");

            return self::SUCCESS;
        }

        if ($user->access_revoked_at !== null) {
            $this->info("Akses {$email} sudah dicabut sejak ".$user->access_revoked_at->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB.');

            return self::SUCCESS;
        }

        if ($refusal = AdminAccess::refusal($user)) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $result = AdminAccess::revoke($user);

        $this->info("Akses {$email} dicabut: tidak bisa masuk panel dan semua sesi login berakhir.");
        $this->line($result['recipient'] ? '- Dihapus dari daftar penerima leads.' : '- Tidak ada di daftar penerima leads.');
        $this->line(match ($result['sheet']) {
            true => '- Dicabut dari Google Sheet.',
            false => '- PERHATIAN: Google Sheet gagal mencabut otomatis. Cabut manual lewat tombol Bagikan (Share).',
            default => '- Google Sheet belum dipasang (tidak ada yang perlu dicabut).',
        });

        return $result['sheet'] === false ? self::FAILURE : self::SUCCESS;
    }
}
