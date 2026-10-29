<?php

namespace App\Filament\Resources\ContactMessages\Pages;

use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use App\Support\LeadSpreadsheet;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class ListContactMessages extends ListRecords
{
    protected static string $resource = ContactMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export ke Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function () {
                    // what the table shows now (search, filters), up to 5000 leads; the same columns as the email attachment and the Google Sheet
                    $leads = $this->getFilteredSortedTableQuery()->limit(5000)->get()->whereInstanceOf(ContactMessage::class);

                    return response()->streamDownload(
                        fn () => print (app(LeadSpreadsheet::class)->bytes($leads)),
                        'leads-'.now('Asia/Jakarta')->format('Ymd-Hi').'.xlsx',
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                    );
                }),
        ];
    }

    /**
     * Warns while no recipient list is set (notifications then fall back to the public email).
     */
    public function getSubheading(): string|Htmlable|null
    {
        $settings = SiteSetting::current();

        if (! $settings->usesFallbackRecipient()) {
            return null;
        }

        return new HtmlString(view('filament.contact-recipients-notice', ['empty' => true, 'fallback' => $settings->email])->render());
    }
}
