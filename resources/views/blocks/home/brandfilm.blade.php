@php
    $video = $settings['brandVideo'] ?? null;
    $block = $sections['brandfilm'] ?? null;
@endphp
{{-- Optional: only with a video uploaded in the admin (Pengaturan Situs > Umum). White section, because the motion graphic is on white.
     main.js plays it once when it is on screen (with reduced motion it gets the player controls instead). --}}
@if ($video)
    <section id="brand" class="section section--white brandfilm">
        <div class="wrap">
            @if ($block && ($block['eyebrow'] || $block['title'] || $block['body']))
                <div class="brandfilm-head reveal">
                    @if ($block['eyebrow'])
                        <p class="eyebrow">{{ $block['eyebrow'] }}</p>
                    @endif
                    @if ($block['title'])
                        <h2>{{ $block['title'] }}</h2>
                    @endif
                    @if ($block['body'])
                        <p class="body-text">{{ $block['body'] }}</p>
                    @endif
                </div>
            @endif
            <div class="brandfilm-frame reveal">
                <video data-brandfilm muted playsinline preload="metadata" aria-label="{{ $settings['companyName'] }}">
                    <source src="{{ $video['url'] }}" type="{{ $video['mime'] }}">
                </video>
            </div>
        </div>
    </section>
@endif
