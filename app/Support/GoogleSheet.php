<?php

namespace App\Support;

use App\Models\ContactMessage;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The lead history in a Google Sheet, through a small Apps Script web app (docs/google-sheet-leads.md).
 *
 * Switched on only when GOOGLE_SHEETS_WEBHOOK_URL is set. Every call answers true or false and NEVER throws: a lead
 * must not be lost, and the visitor must not notice, because Google is slow or down. A call counts as done ONLY
 * when the script answers {"ok":true}: an HTML login page, a redirect to Google sign-in or an error page is a failure,
 * and the lead stays "not synced" (sheet_synced_at empty) until leads:sync-sheet sends it again.
 *
 * The columns and their order are the same as the Excel file (App\Support\LeadSpreadsheet::COLUMNS), column A being
 * the running number "No" (1, 2, 3 ... in the order the leads came in). The visitor's IP and browser are never sent.
 */
final class GoogleSheet
{
    private const TIMEOUT = 10;

    /** Only a Google Sheets address is shown as the "Open Google Sheet" button of the email. */
    private const VIEW_URL_PATTERN = '#^https://docs\.google\.com/spreadsheets/[A-Za-z0-9/_\-.?=&\#%]+$#';

    public static function enabled(): bool
    {
        return filled(config('services.google_sheets.webhook_url'));
    }

    /** The address of the sheet for the email button, or null when it is not set or not a Google Sheets address. */
    public static function viewUrl(): ?string
    {
        $url = trim((string) config('services.google_sheets.view_url'));

        return $url !== '' && preg_match(self::VIEW_URL_PATTERN, $url) === 1 ? $url : null;
    }

    /**
     * Writes the lead to the sheet; on success the lead gets sheet_synced_at. The script skips an ID it already has,
     * so sending a lead twice never makes a second row.
     */
    public static function sync(ContactMessage $lead): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $done = self::call(['action' => 'append', ...self::payload($lead)], $lead->id);

        if ($done) {
            $lead->forceFill(['sheet_synced_at' => now()])->save();
        }

        return $done;
    }

    /**
     * Takes the person out of the sheet's "Share" list (editor, commenter or viewer; the owner stays). true only when
     * the script says it did. Used when an address is removed from the recipients in the admin.
     */
    public static function revoke(string $email): bool
    {
        if (! self::enabled()) {
            return false;
        }

        return self::call(['action' => 'revoke', 'email' => $email], null, revoked: true);
    }

    /**
     * What the script receives: the identifiers, the arrival time, every column by name, and the same row as an
     * ordered list with its headers (the script writes `values` under `headers`, so the sheet always follows the Excel).
     *
     * @return array<string, mixed>
     */
    public static function payload(ContactMessage $lead): array
    {
        return [
            'id' => $lead->id,
            'no' => (int) $lead->lead_no,
            'received_at' => LeadSpreadsheet::received($lead),
            'name' => (string) $lead->name,
            'email' => (string) $lead->email,
            'phone' => (string) $lead->phone,
            'company' => (string) $lead->company,
            'country' => (string) $lead->country,
            'product' => (string) $lead->product_title,
            'product_other' => (string) $lead->product_other,
            'custom_notes' => (string) $lead->custom_notes,
            'volume' => (string) $lead->volume,
            'message' => (string) $lead->message,
            'locale' => strtoupper((string) $lead->locale),
            'headers' => array_keys(LeadSpreadsheet::COLUMNS),
            'values' => LeadSpreadsheet::values($lead),
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private static function call(array $body, ?int $leadId, bool $revoked = false): bool
    {
        try {
            $response = Http::timeout(self::TIMEOUT)
                ->acceptJson()
                ->asJson()
                ->post((string) config('services.google_sheets.webhook_url'), ['secret' => (string) config('services.google_sheets.secret'), ...$body]);

            $json = $response->successful() ? $response->json() : null;
            $ok = is_array($json) && ($json['ok'] ?? null) === true && (! $revoked || ($json['revoked'] ?? null) === true);
        } catch (Throwable $e) {
            // ids and the exception class only: never the address, the secret, the URL or the lead's text
            SecurityLog::event('sheet.failed', ['lead' => $leadId, 'error' => $e::class]);

            return false;
        }

        if (! $ok) {
            SecurityLog::event('sheet.rejected', ['lead' => $leadId, 'action' => $body['action'] ?? null, 'status' => $response->status()]);
        }

        return $ok;
    }
}
