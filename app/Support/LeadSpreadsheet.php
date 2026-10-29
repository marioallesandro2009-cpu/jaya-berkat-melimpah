<?php

namespace App\Support;

use App\Models\ContactMessage;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The leads as an Excel file (.xlsx): one lead for the email attachment (pesan-website-{id}.xlsx), or many for the
 * export in the admin. The columns are the same, in the same order, as the Google Sheet history (see
 * App\Support\GoogleSheet), and never carry the visitor's IP or browser.
 *
 * SECURITY (formula injection): every text is written as a STRING cell and every number as a NUMERIC cell, so a value
 * that starts with = + - or @ is only ever text, never a formula. (Row::fromValues would turn "=1+1" into a formula.)
 */
class LeadSpreadsheet
{
    /** Column title => width in characters; the order is the order in the file and in the Google Sheet. */
    public const COLUMNS = [
        'No' => 6,
        'ID' => 7,
        'Diterima (WIB)' => 19,
        'Nama' => 24,
        'Email' => 30,
        'Telepon' => 20,
        'Perusahaan' => 28,
        'Negara' => 18,
        'Produk' => 28,
        'Ikan lain' => 28,
        'Volume' => 18,
        'Pesan' => 70,
        'Bahasa' => 9,
        'Catatan custom' => 50,
    ];

    /**
     * The file's content for these leads (oldest number first), as a string.
     *
     * @param  iterable<ContactMessage>  $leads
     */
    public function bytes(iterable $leads): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'leads');

        try {
            $options = new Options;
            foreach (array_values(self::COLUMNS) as $i => $width) {
                $options->setColumnWidth((float) $width, $i + 1);
            }

            $writer = new Writer($options);
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('Leads');

            $head = (new Style)->setFontBold()->setFontColor(Color::WHITE)->setBackgroundColor('0D4863')->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
            $writer->addRow(new Row(array_map(fn (string $title): StringCell => new StringCell($title, $head), array_keys(self::COLUMNS)), null));

            $text = (new Style)->setShouldWrapText()->setCellVerticalAlignment(CellVerticalAlignment::TOP);
            $number = (new Style)->setCellVerticalAlignment(CellVerticalAlignment::TOP);

            foreach (self::ordered($leads) as $lead) {
                $writer->addRow(self::row($lead, $text, $number));
            }

            $writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * One lead as the values of a row, in COLUMNS order: numbers as numbers, everything else as text. Shared with
     * the Google Sheet payload.
     *
     * @return list<int|string>
     */
    public static function values(ContactMessage $lead): array
    {
        return [
            (int) $lead->lead_no,
            (int) $lead->id,
            self::received($lead),
            (string) $lead->name,
            (string) $lead->email,
            (string) $lead->phone,
            (string) $lead->company,
            (string) $lead->country,
            (string) $lead->product_title,
            (string) $lead->product_other,
            (string) $lead->volume,
            (string) $lead->message,
            strtoupper((string) $lead->locale),
            (string) $lead->custom_notes,
        ];
    }

    /** "2026-10-27 14:05": when the lead came in, Jakarta time. */
    public static function received(ContactMessage $lead): string
    {
        return (string) $lead->created_at?->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i');
    }

    /**
     * @param  iterable<ContactMessage>  $leads
     * @return Collection<int, ContactMessage>
     */
    private static function ordered(iterable $leads): Collection
    {
        return collect($leads)->sortBy([['lead_no', 'asc'], ['id', 'asc']])->values();
    }

    private static function row(ContactMessage $lead, Style $text, Style $number): Row
    {
        return new Row(array_map(
            fn (int|string $value): NumericCell|StringCell => is_int($value) ? new NumericCell($value, $number) : new StringCell($value, $text),
            self::values($lead),
        ), null);
    }
}
