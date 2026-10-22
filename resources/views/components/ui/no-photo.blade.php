{{-- Stands in for a product or species photo that has not been uploaded yet: the sea gradient, tinted by the category
     colour (--cat, set by the caller), with a quiet fish silhouette. Pure CSS + one small path, nothing to download. --}}
@props(['color' => null])
<span {{ $attributes->class(['no-photo'])->merge(['aria-hidden' => 'true']) }} @if ($color) style="--cat: {{ $color }}" @endif>
    <svg class="no-photo-fish" viewBox="0 0 180 90" focusable="false"><path d="M18 46 C 38 16, 96 8, 142 34 C 150 38, 154 42, 156 46 C 154 50, 150 54, 142 58 C 96 82, 38 76, 18 46 Z M26 46 C 14 38, 8 24, 3 10 C 15 16, 25 23, 35 33 Z M26 46 C 14 54, 8 68, 3 82 C 15 76, 25 69, 35 59 Z M60 22 C 68 7, 86 3, 108 14 C 99 18, 95 22, 91 26 Z" /><circle cx="140" cy="41" r="3.6" /></svg>
</span>
