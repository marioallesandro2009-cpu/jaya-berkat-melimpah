<?php

namespace App\Support;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Taking access away from an administrator who leaves (or is dismissed), and giving it back.
 *
 * Revoking:
 * - closes the panel to the account at once (User::canAccessPanel is checked on every request),
 * - ends every login of the account, "remember me" included,
 * - takes the address off the list that receives the leads (Pengaturan Situs > Kontak),
 * - asks the Google Sheet script to take the address off the sheet's Share list (the owner cannot be removed).
 * The account itself is kept, so there is a record of who had access; "restore" opens it again.
 *
 * Two accounts cannot be revoked: your own, and the last administrator who can still enter (nobody would be left).
 */
final class AdminAccess
{
    /**
     * Why this account must not be revoked or limited, or null when it may be.
     */
    public static function refusal(User $target, ?User $actor = null): ?string
    {
        if ($actor !== null && $actor->is($target)) {
            return 'Anda tidak bisa mencabut atau membatasi akses akun Anda sendiri.';
        }

        if ($target->hasPanelAccess() && ! User::query()->activeAdmins()->whereKeyNot($target->getKey())->exists()) {
            return 'Ini satu-satunya admin yang aktif. Tambahkan admin lain dulu (php artisan admin:create), supaya panel tidak terkunci.';
        }

        return null;
    }

    /**
     * @return array{recipient: bool, sheet: bool|null} whether the address was on the recipient list, and whether
     *                                                  Google removed it from the Share list (null: the Sheet is not set up)
     */
    public static function revoke(User $user): array
    {
        $user->forceFill(['access_revoked_at' => now(), 'access_expires_at' => null, 'remember_token' => Str::random(60)])->save();

        self::endSessions($user);

        $recipient = self::dropFromRecipients($user->email);
        $sheet = GoogleSheet::enabled() ? GoogleSheet::revoke($user->email) : null;

        SecurityLog::event('admin.access_revoked', ['user' => $user->id, 'recipient' => $recipient, 'sheet' => $sheet]);

        return ['recipient' => $recipient, 'sheet' => $sheet];
    }

    /** Opens the panel again. The address is not put back on the recipient list or the sheet: that is a decision of its own. */
    public static function restore(User $user): void
    {
        $user->forceFill(['access_revoked_at' => null])->save();

        SecurityLog::event('admin.access_restored', ['user' => $user->id]);
    }

    /** Access until this moment (contractor, intern); null = no limit. */
    public static function limit(User $user, ?Carbon $until): void
    {
        $user->forceFill(['access_expires_at' => $until])->save();

        SecurityLog::event('admin.access_limited', ['user' => $user->id, 'until' => $until?->toDateTimeString()]);
    }

    private static function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }
    }

    /** true when the address was on the list. The comparison ignores case. */
    private static function dropFromRecipients(string $email): bool
    {
        $settings = SiteSetting::current();
        $all = array_map(fn (mixed $e): string => trim((string) $e), (array) $settings->contact_recipients);
        $kept = array_values(array_filter($all, fn (string $e): bool => mb_strtolower($e) !== mb_strtolower(trim($email))));

        if (count($kept) === count($all)) {
            return false;
        }

        $settings->update(['contact_recipients' => $kept]);

        return true;
    }
}
