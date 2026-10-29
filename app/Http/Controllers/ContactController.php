<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactMessageRequest;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Support\GoogleSheet;
use App\Support\LeadSpreadsheet;
use App\Support\Links;
use App\Support\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * #contact inquiry form: validate, save the lead, email the team after the response.
 *
 * The lead is saved BEFORE any email is attempted and a mail failure never reaches
 * the visitor (it only flags the lead as email_failed for the admin). Works as a
 * plain HTML POST (redirect back with a flash) and as fetch/JSON.
 */
class ContactController extends Controller
{
    public function __invoke(StoreContactMessageRequest $request): JsonResponse|RedirectResponse
    {
        $success = SiteSetting::current()->uiTexts(app()->getLocale())['contact_success'];

        $data = $request->validated();
        $name = $this->clean($data['product'] ?? null);
        $product = $name === null ? null : Product::query()->active()->get()
            ->first(fn (Product $p): bool => $p->translation('name', 'en') === $name);

        $message = ContactMessage::query()->create([
            'name' => $this->clean($data['name']),
            'email' => $data['email'],
            'phone' => $this->clean($data['phone'] ?? null),
            'company' => $this->clean($data['company'] ?? null),
            'country' => $this->clean($data['country'] ?? null),
            'product_id' => $product?->id,
            'product_title' => $name,
            // only meaningful when "Other / multiple" was chosen: the fish asked for, by Latin or English name
            'product_other' => $name === 'Other / multiple' ? $this->clean($data['product_other'] ?? null) : null,
            // the notes of a custom order keep their line breaks
            'custom_notes' => $name === 'Other / multiple' ? $this->notes($data['custom_notes'] ?? null) : null,
            'volume' => $this->clean($data['volume'] ?? null),
            'message' => $this->composeMessage($data['items'] ?? null, $data['message'] ?? null),
            'locale' => app()->getLocale(),
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
        ]);

        dispatch(fn () => self::notify($message))->afterResponse();

        return $this->respond($request, $success);
    }

    /**
     * Email every recipient (one message each, so one bad address cannot block the
     * others). Runs after the response; any failure only flags the lead.
     */
    public static function notify(ContactMessage $message): void
    {
        $recipients = SiteSetting::current()->contactRecipients();
        $failed = $recipients === [];
        $spreadsheet = self::spreadsheet($message);

        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient)->send(new ContactMessageReceived($message, $spreadsheet));
            } catch (Throwable $e) {
                $failed = true;
                // Ids and the exception class only: no address, no SMTP text, no message content.
                SecurityLog::event('contact.email_failed', ['lead' => $message->id, 'error' => $e::class]);
            }
        }

        if ($failed) {
            $message->forceFill(['email_failed' => true])->save();
        }

        // the history sheet comes after the email and does not depend on it; it never throws (a failed call is retried by leads:sync-sheet)
        GoogleSheet::sync($message);
    }

    /**
     * The lead as an Excel file for the email attachment, made once for all recipients. If it cannot be made the
     * email still goes out, without the attachment (the log has the lead id and the exception class, nothing else).
     */
    private static function spreadsheet(ContactMessage $message): ?string
    {
        try {
            return app(LeadSpreadsheet::class)->bytes([$message]);
        } catch (Throwable $e) {
            SecurityLog::event('contact.xlsx_failed', ['lead' => $message->id, 'error' => $e::class]);

            return null;
        }
    }

    private function respond(Request $request, string $text): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $text]);
        }

        return redirect(Links::section('contact'))->with('contact_status', $text);
    }

    /**
     * The visitor's note, preceded by the inquiry list (one product per line) when several products were picked.
     */
    private function composeMessage(?string $items, ?string $message): ?string
    {
        $lines = array_slice(array_values(array_filter(array_map(
            fn (string $line): string => mb_substr((string) $this->clean($line), 0, 120),
            preg_split('/\R/u', (string) $items) ?: [],
        ))), 0, 20);
        $note = filled($message) ? trim((string) $message) : null;

        if ($lines === []) {
            return $note;
        }

        return "Products of interest:\n- ".implode("\n- ", $lines).($note !== null ? "\n\n".$note : '');
    }

    /**
     * Free text for the team: line breaks stay, other control characters go.
     */
    private function notes(?string $value): ?string
    {
        $value = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', str_replace(["\r\n", "\r"], "\n", (string) $value)));

        return $value === '' ? null : $value;
    }

    /**
     * Single-line text without control characters (names go into email headers).
     */
    private function clean(?string $value): ?string
    {
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }
}
