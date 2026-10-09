@php
    use App\Support\Links;

    $block = $sections['statement'] ?? null;
@endphp
@if ($block)
    <section id="story" class="section section--dark statement {{ $block['image'] ? 'statement--photo' : '' }}">
        {{-- Backdrop: the photo uploaded for this block in the admin (Blok Halaman > Foto), else a side view of the sea painted in CSS:
             the waterline and shafts of light at the top, the water darkening towards the bottom. --}}
        <div class="statement-media" aria-hidden="true">
            @if ($block['image'])
                <x-ui.picture :image="$block['image']" sizes="100vw" />
            @else
                <div class="sea-column">
                    <div class="sea-rays"></div>
                    <div class="sea-surface">
                        <svg viewBox="0 0 2400 100" preserveAspectRatio="none" focusable="false"><defs><linearGradient id="sea-surf-a" x1="0" x2="0" y1="1" y2="0"><stop offset="0" stop-color="#bff0fa" stop-opacity=".55"/><stop offset="1" stop-color="#bff0fa" stop-opacity="0"/></linearGradient></defs><path d="M0,46 Q150,30 300,46 Q450,62 600,46 Q750,30 900,46 Q1050,62 1200,46 Q1350,30 1500,46 Q1650,62 1800,46 Q1950,30 2100,46 Q2250,62 2400,46 L2400,0 L0,0 Z" fill="url(#sea-surf-a)"/></svg>
                        <svg viewBox="0 0 2400 100" preserveAspectRatio="none" focusable="false"><path d="M0,30 Q100,18 200,30 Q300,42 400,30 Q500,18 600,30 Q700,42 800,30 Q900,18 1000,30 Q1100,42 1200,30 Q1300,18 1400,30 Q1500,42 1600,30 Q1700,18 1800,30 Q1900,42 2000,30 Q2100,18 2200,30 Q2300,42 2400,30 L2400,0 L0,0 Z" fill="url(#sea-surf-a)"/></svg>
                    </div>
                    <div class="sea-particles"></div>
                </div>
                <div class="depth-scale"><span>{{ __('Surface') }}</span><span>{{ __('Sunlit water') }}</span><span>{{ __('Deep sea') }}</span></div>
            @endif
        </div>
        <div class="wrap">
            <div class="statement-grid">
                <h2 class="display reveal">{{ $block['title'] }}</h2>
                <div class="statement-copy">
                    {{-- The key figures sit in the right column, above the paragraph: real data in the space the grid used to leave empty. --}}
                    @if ($stats)
                        <div class="stats stats--aside" data-stagger>
                            @foreach ($stats as $stat)
                                <div class="stat">
                                    @if ($stat['value'] !== null)
                                        <div class="numeral" data-count="{{ $stat['value'] }}" data-suffix="{{ $stat['suffix'] }}">{{ rtrim(rtrim(number_format($stat['value'], 2, '.', ''), '0'), '.') }}{{ $stat['suffix'] }}</div>
                                    @else
                                        <div class="numeral">{{ $stat['textValue'] }}</div>
                                    @endif
                                    <p class="stat-label">{{ $stat['label'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div class="reveal">
                        @if ($block['body'])
                            <p class="body-text">{{ $block['body'] }}</p>
                        @endif
                        @if ($block['cta'])
                            <a href="{{ $block['ctaUrl'] ?: Links::page('company') }}" class="link-arrow">{{ $block['cta'] }} <span class="arrow" aria-hidden="true">→</span></a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>
@endif
