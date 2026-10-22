@php
    $hero = $sections['hero'] ?? null;
    $texts = $settings['texts'];
    // Hero photos: the slideshow when there are slides, else the photo of the hero block.
    $heroImages = $heroSlides ? array_column($heroSlides, 'image') : array_filter([$hero['image'] ?? null]);
    // 3D ocean layer, built by `npm run build`: ocean3d.min.js (the threejs-water-free sea, WebGPU/WebGL2) or
    // ocean3d-lite.min.js (hand-written WebGL sea, about half the JavaScript). Locally, ?ocean=lite picks the lite one.
    $oceanFile = app()->isLocal() && request('ocean') === 'lite' ? 'ocean3d-lite.min.js' : 'ocean3d.min.js';
    $oceanJs = public_path('js/'.$oceanFile);
    // chosen in the admin (Pengaturan Situs > Umum > Tampilan hero beranda): the 3D sea, or just the photograph / slide show
    $heroMode = $settings['heroMode'] ?? 'auto';
    $hero3d = in_array($heroMode, ['auto', '3d'], true) && is_file($oceanJs);
    // 'auto': phones keep the photograph (the 3D bundle is not even downloaded there); '3d': every device
    $phones3d = $heroMode === '3d';
    $oceanNonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<x-layouts::app :seo="$seo" :settings="$settings" :json-ld="$jsonLd">

    {{-- ==================== HERO (always first) ==================== --}}
    @if ($hero)
        <section class="hero">
            <div class="hero-media" @if (count($heroImages) > 1) data-slides="{{ $settings['heroSlideDuration'] }}" @endif>
                @foreach ($heroImages as $i => $image)
                    <div class="hero-slide {{ $i === 0 ? 'is-active' : '' }}">
                        <x-ui.picture :image="$image" sizes="100vw" :fetch="$i === 0" :lazy="$i > 0" />
                    </div>
                @endforeach
            </div>
            <div class="hero-scrim" aria-hidden="true"></div>
            <div class="hero-light" aria-hidden="true"></div>
            @if ($hero3d)
                {{-- Filled by ocean3d.min.js; stays empty (photo only) with reduced motion, data-saver or no WebGL. --}}
                <div class="hero-3d" data-ocean3d @if (is_file(public_path('models/fishing-boat.glb'))) data-model="{{ asset('models/fishing-boat.glb') }}?v={{ filemtime(public_path('models/fishing-boat.glb')) }}" data-model-sm="{{ asset('models/'.(is_file(public_path('models/fishing-boat-sm.glb')) ? 'fishing-boat-sm.glb' : 'fishing-boat.glb')) }}?v={{ filemtime(public_path('models/'.(is_file(public_path('models/fishing-boat-sm.glb')) ? 'fishing-boat-sm.glb' : 'fishing-boat.glb'))) }}" @endif aria-hidden="true"></div>
            @endif
            <div class="hero-content wrap">
                @if ($hero['eyebrow'])
                    <p class="eyebrow on-dark" data-hero-in="1">{{ $hero['eyebrow'] }}</p>
                @endif
                <h1 class="hero-title" data-hero-in="2">{{ $hero['title'] }}</h1>
                @if ($hero['body'])
                    <p class="hero-sub" data-hero-in="3">{{ $hero['body'] }}</p>
                @endif
                <div class="hero-cta" data-hero-in="4">
                    <a href="{{ $blocks['home'] ? '#'.\App\Models\PageSection::anchorFor($blocks['home'][0]) : '#contact' }}" class="btn btn--primary">{{ $texts['hero_primary_cta'] }} <span class="arrow" aria-hidden="true">→</span></a>
                    <a href="#contact" class="link-arrow">{{ $texts['hero_secondary_cta'] }} <span class="arrow" aria-hidden="true">→</span></a>
                </div>
            </div>
            <div class="hero-scroll" aria-hidden="true">{{ $texts['scroll'] }}</div>
        </section>
    @endif

    {{-- ==================== BLOCKS, in the order set in the admin (Blok Halaman) ==================== --}}
    @foreach ($blocks['home'] as $key)
        @if ($sections[$key]['custom'] ?? false)
            @include('blocks.custom', ['block' => $sections[$key]])
        @else
            @include('blocks.home.'.$key)
        @endif
    @endforeach

    {{-- ==================== CLOSING / CONTACT (always last) ==================== --}}
    <x-sections.contact :section="$sections['contact'] ?? null" :products="$products" :settings="$settings" />

    @if ($hero && $hero3d)
        {{-- The 3D bundle (about 1 MB of JavaScript) waits until the page is settled: loaded, a few quiet seconds for the
             visitor's first reading and clicks, the tab in view and the hero on screen, then an idle moment. Until then the
             hero photograph is the hero; the sea fades in over it. --}}
        <script @if ($oceanNonce) nonce="{{ $oceanNonce }}" @endif>(function () {
            if ({{ $phones3d ? 'false' : 'true' }} && matchMedia('(max-width: 720px)').matches) return;
            // the same gates as ocean3d.js, checked before 1 MB is downloaded for nothing
            var c = navigator.connection || {};
            if (matchMedia('(prefers-reduced-motion: reduce)').matches || c.saveData || /(^|-)2g|3g/.test(c.effectiveType || '')
                || (navigator.deviceMemory && navigator.deviceMemory < 4) || (navigator.hardwareConcurrency && navigator.hardwareConcurrency < 4)) return;
            var src = '{{ asset('js/'.$oceanFile) }}?v={{ filemtime($oceanJs) }}', nonce = document.currentScript && document.currentScript.nonce;
            var hero = document.querySelector('.hero'), done = false;
            function load() {
                if (done) return;
                done = true;
                var s = document.createElement('script'); s.src = src; if (nonce) s.nonce = nonce; document.head.appendChild(s);
            }
            function idle() { 'requestIdleCallback' in window ? requestIdleCallback(load, { timeout: 4000 }) : setTimeout(load, 200); }
            function whenSeen() {           // the tab is in front and the hero is on screen
                if (document.hidden) { document.addEventListener('visibilitychange', whenSeen, { once: true }); return; }
                if (!hero || !('IntersectionObserver' in window)) { idle(); return; }
                var io = new IntersectionObserver(function (e) { if (e[0].isIntersecting) { io.disconnect(); idle(); } });
                io.observe(hero);
            }
            function settled() { setTimeout(whenSeen, 3500); }
            document.readyState === 'complete' ? settled() : addEventListener('load', settled, { once: true });
        })();</script>
    @endif

</x-layouts::app>
