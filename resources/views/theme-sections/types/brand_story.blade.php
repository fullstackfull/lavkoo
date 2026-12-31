@use('App\Services\Theme\Studio\PictureTones')
{{-- The story of a brand: its photograph, its words, and its mark on the seam between the two. Words that would lie on what the photograph shows make it step aside. --}}
@php
    $brand = $__resolver->brand((int) ($s['brand_id'] ?? 0));
    $tones = app(PictureTones::class);
    $place = $s['media_side'] === 'end' ? 'end' : 'start';
    $stepsAside = $s['style'] === 'over' && $tones->wouldLieUnder(place: $place, address: $s['image'] ?? null, section: $s);
@endphp
<div class="lk-story is-{{ $s['style'] }} {{ $s['media_side'] === 'end' ? 'is-reversed' : '' }} {{ $stepsAside ? 'is-aside' : '' }} ml-reveal" @if ($stepsAside) style="{{ $tones->style(address: $s['image'], edge: PictureTones::edgeUnder(place: $place, section: $s)) }}" @endif>
    <div class="lk-story__media">@include('theme-sections.partials.picture', ['card' => $s, 'section' => $s])</div>
    @if ($s['logo'] && $brand)
        <x-lk.plate class="lk-story__logo"><img {{ sizedPicture(getStorageImages(path: $brand->image_full_url, type: 'brand'), sizes: '120px') }} alt="{{ $brand->name }}" width="120" height="80" loading="lazy" decoding="async"></x-lk.plate>
    @endif
    <div class="lk-story__words">
        @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
        @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
        @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
        @if ($brand)
            <a class="ml-btn" href="{{ route('products', ['brand_id' => $brand->id, 'data_from' => 'brand']) }}">{{ $s['button_text'] ?: translate('discover_the_brand') }}</a>
        @endif
    </div>
</div>
