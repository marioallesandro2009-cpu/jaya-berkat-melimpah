<?php

namespace App\Mail;

use App\Models\ContactMessage;
use App\Models\SiteSetting;
use App\Support\GoogleSheet;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Lead notification for the team. From = MAIL_FROM_ADDRESS (set in .env, not editable
 * in the admin), Reply-To = the visitor, so "Reply" answers the prospect directly.
 * The subject follows the visitor's language (Kontak tab); the body is always Indonesian.
 * The lead also comes as an Excel file, pesan-website-{id}.xlsx.
 */
class ContactMessageReceived extends Mailable
{
    /** @param  string|null  $spreadsheet  the .xlsx of this lead (App\Support\LeadSpreadsheet); null = send without it */
    public function __construct(public ContactMessage $lead, public ?string $spreadsheet = null)
    {
        $this->locale('id');
    }

    public function envelope(): Envelope
    {
        $subject = SiteSetting::current()->uiTexts($this->lead->locale)['contact_email_subject'];

        return new Envelope(
            replyTo: [new Address($this->lead->email, $this->lead->name)],
            subject: str_replace(':name', $this->lead->name, $subject),
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if ($this->spreadsheet === null) {
            return [];
        }

        $bytes = $this->spreadsheet;

        return [Attachment::fromData(fn (): string => $bytes, "pesan-website-{$this->lead->id}.xlsx")
            ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')];
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.contact-message',
            with: ['lead' => $this->lead, 'localeName' => strtoupper($this->lead->locale), 'sheetUrl' => GoogleSheet::viewUrl()],
        );
    }
}
