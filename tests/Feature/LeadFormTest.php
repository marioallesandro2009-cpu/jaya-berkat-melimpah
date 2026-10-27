<?php

use App\Models\ContactMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    seedSite();
    RateLimiter::clear('contact');
});

$payload = fn (array $extra = []): array => [
    'name' => 'Ann Buyer', 'email' => 'ann@buyer.test', 'company' => 'Buyer Ltd', 'country' => 'Japan',
    'product' => 'Yellowfin Tuna Whole', 'message' => 'Please quote 2 tons per month.', ...$extra,
];

it('saves the lead before it emails anyone, and the visitor never waits for the mail', function () use ($payload) {
    Mail::fake();

    $this->postJson('/contact', $payload())->assertOk()->assertJson(['ok' => true]);

    $lead = ContactMessage::query()->firstOrFail();
    expect($lead->status)->toBe('new')->and($lead->sheet_synced_at)->toBeNull()->and($lead->email_failed)->toBeFalse();
});

it('strips control characters from the one-line fields (the name goes into mail headers)', function () use ($payload) {
    $this->postJson('/contact', $payload(['name' => "Ann\r\nBcc: evil@x.test\x00", 'company' => "Buyer\tLtd"]))->assertOk();

    $lead = ContactMessage::query()->firstOrFail();
    expect($lead->name)->not->toMatch('/[\x00-\x1F]/')->and($lead->company)->toBe('Buyer Ltd');
});

it('checks the email, the phone pattern and the length limits', function (array $bad, string $field) use ($payload) {
    $this->postJson('/contact', $payload($bad))->assertStatus(422)->assertJsonValidationErrors([$field]);
    expect(ContactMessage::query()->count())->toBe(0);
})->with([
    'email too long' => [['email' => str_repeat('a', 185).'@x.test'], 'email'],
    'phone with letters' => [['phone' => 'call me maybe'], 'phone'],
    'name too long' => [['name' => str_repeat('n', 121)], 'name'],
    'message too long' => [['message' => str_repeat('m', 3001)], 'message'],
]);

it('answers a plain (no JavaScript) post with a redirect and a flash, and errors in the contact bag', function () use ($payload) {
    $this->post('/contact', $payload())->assertRedirect()->assertSessionHas('contact_status');

    $this->post('/contact', ['name' => 'x'])->assertRedirect()->assertSessionHasErrors(['email', 'company', 'country', 'product', 'message'], null, 'contact');
});

it('pretends success to a bot and keeps nothing: no lead, no email', function () use ($payload) {
    Mail::fake();

    $this->postJson('/contact', $payload(['website' => 'http://spam.test']))->assertOk()->assertJson(['ok' => true]);
    $this->post('/contact', $payload(['website' => 'x']))->assertRedirect()->assertSessionHas('contact_status');

    expect(ContactMessage::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

it('limits the sixth inquiry from one visitor within 15 minutes', function () use ($payload) {
    foreach (range(1, 5) as $i) {
        $this->postJson('/contact', $payload())->assertOk();
    }
    $this->postJson('/contact', $payload())->assertStatus(429);
    expect(ContactMessage::query()->count())->toBe(5);
});

it('asks for a message of 10 to 3000 characters', function (?string $message) use ($payload) {
    $extra = $message === null ? [] : ['message' => $message];
    $request = $payload($extra);
    if ($message === null) {
        unset($request['message']);
    }

    $this->postJson('/contact', $request)->assertStatus(422)->assertJsonValidationErrors(['message']);
    expect(ContactMessage::query()->count())->toBe(0);
})->with(['missing' => [null], 'blank' => ['   '], 'too short' => ['Hi there']]);

it('shows the message field as required, outside the folded optional block', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $optional = substr($html, strpos($html, '<details class="field-more"'));

    expect($html)->toMatch('/<textarea id="f-message"[^>]*required/')
        ->and(substr($optional, 0, strpos($optional, '</details>')))->not->toContain('f-message');
});
