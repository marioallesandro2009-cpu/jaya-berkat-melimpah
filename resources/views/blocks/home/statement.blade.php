@php
    use App\Support\Links;

    $block = $sections['statement'] ?? null;
@endphp
@if ($block)
    <section id="story" class="section section--dark statement {{ $block['image'] ? 'statement--photo' : '' }}">
        {{-- Backdrop: the photo uploaded for this block in the admin (Blok Halaman > Foto), else a side view of the sea painted in CSS:
             shafts of light at the top, the water darkening towards the bottom (no waterline: the hero melts straight into it). --}}
        <div class="statement-media" aria-hidden="true">
            @if ($block['image'])
                <x-ui.picture :image="$block['image']" sizes="100vw" />
            @else
                <div class="sea-column">
                    <div class="sea-rays"></div>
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
