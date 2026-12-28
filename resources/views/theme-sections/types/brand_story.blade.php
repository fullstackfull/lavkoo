{{-- The story of a brand: its photograph, its words, and its mark on the seam between the two. --}}
@php $brand = $__resolver->brand((int) ($s['brand_id'] ?? 0)); @endphp
<div class="lk-story is-{{ $s['style'] }} {{ $s['media_side'] === 'end' ? 'is-reversed' : '' }} ml-reveal">
    <div class="lk-story__media">@include('theme-sections.partials.picture', ['card' => $s, 'section' => $s])</div>
    @if ($s['logo'] && $brand)
        <x-lk.plate class="lk-story__logo"><img src="{{ getStorageImages(path: $brand->image_full_url, type: 'brand') }}" alt="{{ $brand->name }}" width="120" height="80" loading="lazy" decoding="async"></x-lk.plate>
    @endif
    <div class="lk-story__words">
        @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
        @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
        @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
        @if ($brand)
            <a class="ml-btn" href="{{ route('products', ['brand_id' => $brand->id, 'data_from' => 'brand']) }}">{{ $s['button_text'] ?: translate('discover_the_brand') }}<x-lk.icon name="arrow-end" directional /></a>
        @endif
    </div>
</div>
