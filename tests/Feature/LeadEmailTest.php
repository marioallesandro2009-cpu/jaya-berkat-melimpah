<?php

use App\Http\Controllers\ContactController;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    seedSite();
    RateLimiter::clear('contact');
});

function lead(array $extra = []): ContactMessage
{
    return ContactMessage::query()->create([
        'name' => 'Ann Buyer', 'email' => 'ann@buyer.test', 'company' => 'Buyer Ltd', 'country' => 'Japan',
        'product_title' => 'Grouper', 'message' => 'Please quote 2 tons per month.', 'locale' => 'en', ...$extra,
    ]);
}

function setRecipients(array $emails): void
{
    SiteSetting::current()->update(['contact_recipients' => $emails]);
}

it('sends one email to each recipient listed in the admin, with the visitor as reply-to', function () {
    Mail::fake();
    setRecipients(['sales@jbm.test', 'boss@jbm.test', 'owner@gmail.test']);

    $this->postJson('/contact', ['name' => 'Ann Buyer', 'email' => 'ann@buyer.test', 'company' => 'Buyer Ltd', 'country' => 'Japan', 'product' => 'Grouper', 'message' => 'Please quote 2 tons per month.'])->assertOk();

    Mail::assertSent(ContactMessageReceived::class, 3);
    foreach (['sales@jbm.test', 'boss@jbm.test', 'owner@gmail.test'] as $to) {
        Mail::assertSent(ContactMessageReceived::class, fn (ContactMessageReceived $m): bool => $m->hasTo($to) && count($m->to) === 1 && $m->hasReplyTo('ann@buyer.test'));
    }
    expect(ContactMessage::query()->firstOrFail()->email_failed)->toBeFalse();
});

it('uses the company email when no recipient is listed', function () {
    Mail::fake();
    setRecipients([]);

    ContactController::notify(lead());

    Mail::assertSent(ContactMessageReceived::class, fn (ContactMessageReceived $m): bool => $m->hasTo('info@jbmelimpah.com'));
});

it('keeps sending when one address fails and flags the lead', function () {
    $fake = Mail::fake();
    Mail::swap(new class($fake)
    {
        public function __construct(private $fake) {}

        public function to($recipient)
        {
            if ($recipient === 'broken@jbm.test') {
                throw new RuntimeException('550 mailbox unavailable');
            }

            return $this->fake->to($recipient);
        }
    });
    setRecipients(['first@jbm.test', 'broken@jbm.test', 'last@jbm.test']);
    $lead = lead();

    ContactController::notify($lead);

    $fake->assertSent(ContactMessageReceived::class, 2);
    $fake->assertSent(ContactMessageReceived::class, fn ($m): bool => $m->hasTo('first@jbm.test'));
    $fake->assertSent(ContactMessageReceived::class, fn ($m): bool => $m->hasTo('last@jbm.test'));
    expect($lead->fresh()->email_failed)->toBeTrue();
});

it('logs a failed email by lead id and exception class only: no address, no SMTP text, no message', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('550 mailbox broken@jbm.test unavailable: Please quote 2 tons per month.'));
    $lines = [];
    Log::shouldReceive('channel')->with('security')->andReturnSelf();
    Log::shouldReceive('info')->andReturnUsing(function (string $event, array $context = []) use (&$lines): void {
        $lines[] = $event.' '.json_encode($context);
    });
    setRecipients(['broken@jbm.test']);
    $lead = lead();

    ContactController::notify($lead);

    $text = implode("\n", $lines);
    expect($text)->toContain('contact.email_failed')->toContain((string) $lead->id)->toContain('RuntimeException')
        ->not->toContain('broken@jbm.test')->not->toContain('mailbox')->not->toContain('quote 2 tons');
    expect($lead->fresh()->email_failed)->toBeTrue();
});

it('sends from the .env address with the visitor as reply-to; the subject follows the visitor, the body is Indonesian', function () {
    config(['mail.from.address' => 'noreply@jbm.test', 'mail.from.name' => 'JBM', 'mail.default' => 'array']);

    Mail::mailer('array')->to('sales@jbm.test')->send(new ContactMessageReceived(lead(['name' => 'Budi', 'locale' => 'id'])));
    $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
    expect($sent->getFrom()[0]->getAddress())->toBe('noreply@jbm.test')->and($sent->getReplyTo()[0]->getAddress())->toBe('ann@buyer.test');

    $id = new ContactMessageReceived(lead(['name' => 'Budi', 'locale' => 'id']));
    $id->assertHasSubject(str_replace(':name', 'Budi', SiteSetting::current()->uiTexts('id')['contact_email_subject']));
    $id->assertSeeInHtml('Permintaan baru dari website');

    $en = new ContactMessageReceived(lead(['name' => 'Ann', 'locale' => 'en']));
    $en->assertHasSubject(str_replace(':name', 'Ann', SiteSetting::current()->uiTexts('en')['contact_email_subject']));
    $en->assertSeeInHtml('Permintaan baru dari website');
});

it('shows every field in the table, the message in a panel and a reply button to the visitor', function () {
    $html = (new ContactMessageReceived(lead(['phone' => '+81 3 1234 5678', 'volume' => '5 tons / month', 'product_other' => 'Plectropomus leopardus'])))->render();

    expect($html)->toContain('Ann Buyer')->toContain('ann@buyer.test')->toContain('+81 3 1234 5678')->toContain('Buyer Ltd')->toContain('Japan')
        ->toContain('Grouper')->toContain('Plectropomus leopardus')->toContain('5 tons / month')->toContain('Please quote 2 tons per month.')
        ->toContain('href="mailto:ann@buyer.test"')->toContain('Balas ke Ann Buyer');
});

it('cannot break the markdown table with a pipe typed by the visitor', function () {
    $html = (new ContactMessageReceived(lead(['name' => 'Ann | Evil', 'company' => 'A|B Ltd', 'volume' => '1|2'])))->render();

    expect($html)->toContain('A¦B Ltd')->toContain('1¦2')->toMatch('/<td[^>]*>Ann ¦ Evil<\/td>/');
});
