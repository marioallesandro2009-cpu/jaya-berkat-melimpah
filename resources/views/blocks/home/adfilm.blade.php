@php
    $video = $settings['adVideo'] ?? null;
    $block = $sections['adfilm'] ?? null;
@endphp
{{-- Optional: only with a video uploaded in the admin (Pengaturan Situs > Umum). Built to cost nothing until it is used: the section
     is a poster (small, lazy) with a play button, and the video file is only requested when a visitor presses play (main.js).
     Without JavaScript the button is a plain link to the file. Turn it off in the admin: Blok Halaman > Video iklan. --}}
@if ($video)
    <section id="film" class="section section--dark adfilm">
        <div class="wrap">
            @if ($block && ($block['eyebrow'] || $block['title'] || $block['body']))
                <div class="adfilm-head reveal">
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
            <div class="adfilm-frame reveal" data-adfilm data-src="{{ $video['url'] }}" data-type="{{ $video['mime'] }}" @if ($video['poster']) data-poster="{{ $video['poster'] }}" @endif>
                <a class="adfilm-play" href="{{ $video['url'] }}" target="_blank" rel="noopener" aria-label="{{ __('Play the film') }}">
                    @if ($video['poster'])
                        <img src="{{ $video['poster'] }}" alt="" width="1280" height="720" loading="lazy" decoding="async">
                    @endif
                    <span class="adfilm-btn" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30" focusable="false"><path fill="currentColor" d="M8 5.2v13.6a1 1 0 0 0 1.5.86l11-6.8a1 1 0 0 0 0-1.72l-11-6.8A1 1 0 0 0 8 5.2Z"/></svg></span>
                    <span class="adfilm-label">{{ __('Watch the film') }} <small>{{ number_format($video['megabytes'], 1) }} MB</small></span>
                </a>
            </div>
        </div>
    </section>
@endif
