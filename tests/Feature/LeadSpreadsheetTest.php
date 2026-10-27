<?php

use App\Http\Controllers\ContactController;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use App\Support\LeadSpreadsheet;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function () {
    seedSite();
    RateLimiter::clear('contact');
});

function newLead(array $extra = []): ContactMessage
{
    return ContactMessage::query()->create([
        'name' => 'Ann Buyer', 'email' => 'ann@buyer.test', 'company' => 'Buyer Ltd', 'country' => 'Japan',
        'product_title' => 'Grouper', 'message' => 'Please quote 2 tons per month.', 'locale' => 'en', 'ip' => '203.0.113.9', 'user_agent' => 'SecretBrowser/1.0', ...$extra,
    ]);
}

/**
 * Reads an .xlsx back: [row => [cell, cell, ...]] with the openspout cell objects.
 *
 * @return list<list<Cell>>
 */
function readXlsx(string $bytes): array
{
    $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
    file_put_contents($path, $bytes);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->getCells();
        }
    }
    $reader->close();
    unlink($path);

    return $rows;
}

it('numbers the leads 1, 2, 3 in the order they come in, and starts again at 1 when they are all gone', function () {
    $a = newLead();
    $b = newLead(['name' => 'Budi']);
    $c = newLead(['name' => 'Citra']);

    expect([$a->lead_no, $b->lead_no, $c->lead_no])->toBe([1, 2, 3]);

    ContactMessage::query()->delete();
    expect(newLead()->lead_no)->toBe(1);
});

it('writes the lead as an xlsx with a bold title row and the same columns as the sheet', function () {
    $rows = readXlsx((new LeadSpreadsheet)->bytes([newLead(['phone' => '+81 3 1234 5678', 'volume' => '5 tons / month', 'product_other' => 'Plectropomus leopardus'])]));

    expect($rows)->toHaveCount(2);
    expect(array_map(fn (Cell $c) => $c->getValue(), $rows[0]))->toBe(array_keys(LeadSpreadsheet::COLUMNS));
    $values = array_map(fn (Cell $c) => $c->getValue(), $rows[1]);
    expect($values[0])->toBe(1)->and($values[3])->toBe('Ann Buyer')->and($values[4])->toBe('ann@buyer.test')->and($values[5])->toBe('+81 3 1234 5678')
        ->and($values[8])->toBe('Grouper')->and($values[9])->toBe('Plectropomus leopardus')->and($values[10])->toBe('5 tons / month')
        ->and($values[11])->toBe('Please quote 2 tons per month.')->and($values[12])->toBe('EN');
});

it('shows the arrival time in Jakarta time', function () {
    $lead = newLead();
    $lead->forceFill(['created_at' => '2026-10-27 03:05:00'])->save();   // UTC

    expect(LeadSpreadsheet::received($lead->fresh()))->toBe('2026-10-27 10:05');
});

/** The raw sheet XML of an .xlsx: what Excel itself reads (the openspout reader guesses formulas from a leading "="). */
function sheetXml(string $bytes): string
{
    $path = tempnam(sys_get_temp_dir(), 'x');
    file_put_contents($path, $bytes);
    $zip = new ZipArchive;
    $zip->open($path);
    $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    return $xml;
}

it('keeps a typed formula as text: =1+1, +cmd, -2 and @SUM never become formulas', function (string $evil) {
    $xml = sheetXml((new LeadSpreadsheet)->bytes([newLead(['name' => $evil, 'company' => $evil, 'message' => $evil])]));

    // no formula element anywhere, and the three cells are inline text holding the value as typed
    expect($xml)->not->toContain('<f>')->not->toContain('<f ');
    $sheet = simplexml_load_string($xml);
    foreach (['D2', 'G2', 'L2'] as $ref) {
        $cell = $sheet->xpath('//*[local-name()="c"][@r="'.$ref.'"]')[0];
        expect((string) $cell['t'])->toBe('inlineStr')->and((string) $cell->is->t)->toBe($evil);
    }
})->with(['=1+1', '+cmd|\' /C calc\'!A0', '-2+3', '@SUM(1+1)', '=HYPERLINK("http://evil.test","x")']);

it('writes the numbers as numbers and never carries the IP or the browser', function () {
    $bytes = (new LeadSpreadsheet)->bytes([newLead()]);
    $rows = readXlsx($bytes);

    expect($rows[1][0])->toBeInstanceOf(Cell\NumericCell::class)->and($rows[1][1])->toBeInstanceOf(Cell\NumericCell::class);

    $zip = new ZipArchive;
    $path = tempnam(sys_get_temp_dir(), 'z');
    file_put_contents($path, $bytes);
    $zip->open($path);
    $all = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $all .= $zip->getFromIndex($i);
    }
    $zip->close();
    unlink($path);

    expect($all)->not->toContain('203.0.113.9')->not->toContain('SecretBrowser');
});

it('orders several leads by their number, for the export', function () {
    $leads = [newLead(['name' => 'C']), newLead(['name' => 'A']), newLead(['name' => 'B'])];

    $rows = readXlsx((new LeadSpreadsheet)->bytes(array_reverse($leads)));

    expect(array_column(array_map(fn ($r) => array_map(fn (Cell $c) => $c->getValue(), $r), array_slice($rows, 1)), 3))->toBe(['C', 'A', 'B']);
});

it('attaches pesan-website-{id}.xlsx to every notification email', function () {
    Mail::fake();
    SiteSetting::current()->update(['contact_recipients' => ['sales@jbm.test', 'boss@jbm.test']]);
    $lead = newLead();

    ContactController::notify($lead);

    Mail::assertSent(ContactMessageReceived::class, 2);
    Mail::assertSent(ContactMessageReceived::class, function (ContactMessageReceived $mail) use ($lead): bool {
        $attachment = $mail->attachments()[0] ?? null;

        return $attachment !== null && $mail->hasTo('sales@jbm.test') && $mail->spreadsheet !== null && str_starts_with($mail->spreadsheet, 'PK')
            && (new ReflectionProperty($attachment, 'as'))->getValue($attachment) === "pesan-website-{$lead->id}.xlsx";
    });
});

it('still sends the email, without the attachment, when the file cannot be made', function () {
    Mail::fake();
    $this->mock(LeadSpreadsheet::class)->shouldReceive('bytes')->andThrow(new RuntimeException('disk full'));
    $lead = newLead();

    ContactController::notify($lead);

    Mail::assertSent(ContactMessageReceived::class, fn (ContactMessageReceived $mail): bool => $mail->spreadsheet === null && $mail->attachments() === []);
    expect($lead->fresh()->email_failed)->toBeFalse();
});
