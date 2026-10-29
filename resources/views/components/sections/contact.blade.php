@props(['section' => null, 'products' => [], 'settings'])
@php
    use App\Http\Middleware\GuardContactForm;
    use App\Support\Links;
    use App\Support\Turnstile;

    $errors = session('errors')?->getBag('contact');
    $status = session('contact_status');
    $failure = session('contact_error');
    $field = fn (string $name): ?string => $errors?->first($name);
    $texts = $settings['texts'];
@endphp
<section id="contact" class="section section--secondary">
    <div class="wrap contact">
        <div class="contact-intro reveal">
            <h2>{{ $section['title'] ?? '' }}</h2>
            @if ($section['body'] ?? null)
                <p class="body-text" style="margin-top: var(--space-sm);">{{ $section['body'] }}</p>
            @endif
            <ul class="contact-direct">
                @if ($settings['contactPerson'])
                    <li>{{ $settings['contactPerson'] }}</li>
                @endif
                @if ($settings['whatsappUrl'])
                    <li><a href="{{ $settings['whatsappUrl'] }}" target="_blank" rel="noopener">{{ __('WhatsApp') }}: {{ $settings['whatsappNumber'] }}</a></li>
                @endif
                @if ($settings['email'])
                    <li><a href="mailto:{{ $settings['email'] }}">{{ $settings['email'] }}</a></li>
                @endif
            </ul>
        </div>

        <form class="inquiry reveal {{ $status ? 'is-sent' : '' }}" id="inquiry-form" method="post" action="{{ Links::contactAction() }}" novalidate
              data-sending="{{ $texts['form_sending'] }}" data-error="{{ $texts['contact_error'] }}" data-check="{{ __('Please check the form.') }}">
            @csrf
            {{-- Shown in place of the fields once the inquiry is saved (by main.js, or after the plain POST without JavaScript). --}}
            <div class="form-success" id="form-success" tabindex="-1" @if (! $status) hidden @endif>
                <span class="form-success-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" focusable="false"><path d="M5 12.5l4.2 4.2L19 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" /></svg></span>
                <p class="form-success-text" data-success-text>{{ $status }}</p>
                <a href="{{ Links::section('contact') }}" class="link-arrow" data-form-again>{{ $texts['form_send_another'] }} <span class="arrow" aria-hidden="true">→</span></a>
            </div>
            {{-- Honeypot: invisible to people, bots fill it in (see GuardContactForm). --}}
            <div class="hp" aria-hidden="true"><label>Website <input type="text" name="{{ GuardContactForm::HONEYPOT }}" tabindex="-1" autocomplete="off"></label></div>

            <div class="field-row">
                <div class="field">
                    <label for="f-name">{{ $texts['form_name'] }}</label>
                    <input id="f-name" name="name" type="text" autocomplete="name" required value="{{ old('name') }}" @if ($field('name')) aria-invalid="true" aria-describedby="e-name" @endif>
                    <p class="field-error" id="e-name">{{ $field('name') }}</p>
                </div>
                <div class="field">
                    <label for="f-company">{{ $texts['form_company'] }}</label>
                    <input id="f-company" name="company" type="text" autocomplete="organization" required value="{{ old('company') }}" @if ($field('company')) aria-invalid="true" aria-describedby="e-company" @endif>
                    <p class="field-error" id="e-company">{{ $field('company') }}</p>
                </div>
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="f-email">{{ $texts['form_email'] }}</label>
                    <input id="f-email" name="email" type="email" autocomplete="email" required value="{{ old('email') }}" @if ($field('email')) aria-invalid="true" aria-describedby="e-email" @endif>
                    <p class="field-error" id="e-email">{{ $field('email') }}</p>
                </div>
                <div class="field">
                    <label for="f-country">{{ $texts['form_country'] }}</label>
                    <input id="f-country" name="country" type="text" autocomplete="country-name" required value="{{ old('country') }}" @if ($field('country')) aria-invalid="true" aria-describedby="e-country" @endif>
                    <p class="field-error" id="e-country">{{ $field('country') }}</p>
                </div>
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="f-product">{{ $texts['form_product'] }}</label>
                    <select id="f-product" name="product" required @if ($field('product')) aria-invalid="true" aria-describedby="e-product" @endif>
                        <option value="">{{ $texts['form_product_select'] }}</option>
                        @foreach ($products as $product)
                            <option value="{{ $product['value'] }}" @selected(old('product', request('product')) === $product['value'])>{{ $product['name'] }}</option>
                        @endforeach
                        <option value="Other / multiple" @selected(old('product') === 'Other / multiple')>{{ $texts['form_product_other'] }}</option>
                    </select>
                    <p class="field-error" id="e-product">{{ $field('product') }}</p>
                </div>
            </div>
            {{-- A custom order, or a fish that is not in the list: shown when "Other / multiple" is chosen (always shown without JavaScript). --}}
            <div class="field field-other @if (old('product', request('product')) === 'Other / multiple') is-on @endif" id="field-other">
                <label for="f-product-other">{{ $texts['form_product_other_detail'] }}</label>
                <input id="f-product-other" name="product_other" type="text" maxlength="150" autocomplete="off" placeholder="{{ $texts['form_product_other_placeholder'] }}" value="{{ old('product_other') }}">
                <p class="field-error" id="e-product-other"></p>
                <label for="f-custom-notes" style="margin-top: var(--space-sm);">{{ $texts['form_custom_notes'] }}</label>
                <textarea id="f-custom-notes" name="custom_notes" rows="3" maxlength="1000" placeholder="{{ $texts['form_custom_notes_placeholder'] }}">{{ old('custom_notes') }}</textarea>
            </div>
            {{-- Filled by the inquiry list script (several products, one quote); hidden when the list is empty. --}}
            <div class="inquiry-picked" data-inquiry-picked hidden>
                <p class="inquiry-picked-title">{{ $texts['inquiry_items'] }}</p>
                <ul class="inquiry-picked-list"></ul>
                <input type="hidden" name="items" id="f-items" value="">
            </div>
            <div class="field">
                <label for="f-message">{{ $texts['form_message'] }}</label>
                <textarea id="f-message" name="message" rows="4" required minlength="10" maxlength="3000" @if ($field('message')) aria-invalid="true" aria-describedby="e-message" @endif>{{ old('message') }}</textarea>
                <p class="field-error" id="e-message">{{ $field('message') }}</p>
            </div>
            {{-- Optional fields: folded on phones by main.js (all open without JavaScript, and whenever one has a value or an error). --}}
            <details class="field-more" open>
                <summary>{{ $texts['form_more'] }}</summary>
                <div class="field-row">
                    <div class="field">
                        <label for="f-phone">{{ $texts['form_phone'] }} <span class="opt">({{ $texts['form_optional'] }})</span></label>
                        <input id="f-phone" name="phone" type="tel" autocomplete="tel" value="{{ old('phone') }}" @if ($field('phone')) aria-invalid="true" aria-describedby="e-phone" @endif>
                        <p class="field-error" id="e-phone">{{ $field('phone') }}</p>
                    </div>
                    <div class="field">
                        <label for="f-volume">{{ $texts['form_volume'] }} <span class="opt">({{ $texts['form_optional'] }})</span></label>
                        <input id="f-volume" name="volume" type="text" placeholder="{{ $texts['form_volume_placeholder'] }}" value="{{ old('volume') }}">
                    </div>
                </div>
            </details>

            @if (Turnstile::enabled())
                <div class="cf-turnstile" data-sitekey="{{ Turnstile::siteKey() }}"></div>
                <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer @if ($nonce = \Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ $nonce }}" @endif></script>
            @endif

            <p class="form-status {{ $failure ? 'is-error' : '' }}" id="form-status" role="status" aria-live="polite">{{ $failure }}</p>
            <div class="form-actions">
                <button type="submit" class="btn btn--primary btn--submit"><span class="btn-spinner" aria-hidden="true"></span><span class="btn-label">{{ $texts['form_submit'] }}</span> <span class="arrow" aria-hidden="true">→</span></button>
                @if ($settings['whatsappUrl'])
                    <a href="{{ $settings['whatsappUrl'] }}" class="link-arrow" target="_blank" rel="noopener">{{ $texts['form_whatsapp'] }} <span class="arrow" aria-hidden="true">→</span></a>
                @endif
            </div>
        </form>
    </div>
</section>
