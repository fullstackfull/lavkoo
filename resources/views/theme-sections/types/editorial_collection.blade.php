@use('App\Services\Theme\Studio\PictureTones')
{{-- A story and its products. `side`: the photograph stands beside them; `over`: they stand on its lower edge; `wide`: it has no frame at all and goes over into the page. --}}
{{-- Beside the picture the products stand in rows of two, and a last one alone would leave a hole. --}}
@php $__shown = $s['layout'] === 'side' && count($sliderProducts) > 2 ? $sliderProducts->take(intdiv(count($sliderProducts), 2) * 2) : $sliderProducts; @endphp
@php
    $__tones = app(PictureTones::class);
    $__under = $__tones->style(address: ($s['image_mobile'] ?? null) ?: $s['image'], edge: 'bottom') . ($s['layout'] === 'over' ? $__tones->style(address: $s['image'], edge: 'right', as: '-wide') : '');
@endphp
<div class="lk-edit is-{{ $s['layout'] }} {{ $s['media_side'] === 'end' ? 'is-reversed' : '' }}" @if ($s['image'] && $__under) style="{{ $__under }}" @endif>
    <div class="lk-edit__cover ml-reveal {{ $s['image'] ? '' : 'is-bare' }}">
        @if ($s['image'])<div class="lk-edit__media">@include('theme-sections.partials.picture', ['card' => $s, 'section' => $s])</div>@endif
        <div class="lk-edit__words">
            @if ($s['eyebrow'])<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
            @if ($s['title'])<h2>{{ $s['title'] }}</h2>@endif
            @if ($s['subtitle'])<p>{{ $s['subtitle'] }}</p>@endif
            @if ($s['link'] ?: $viewAllUrl)<a class="ml-btn" href="{{ $s['link'] ?: $viewAllUrl }}">{{ $s['button_text'] ?: translate('view_all') }}<x-lk.icon name="arrow-end" directional /></a>@endif
        </div>
    </div>
    <div class="lk-edit__products lk-items">
        @foreach ($__shown as $product)
            <div class="ml-reveal" data-delay="{{ $loop->index % 6 }}">
                @include('theme-sections.partials.product-card', ['product' => $product, 'addToCart' => (bool) $s['add_to_cart'], 'wishlisted' => $__wishlisted])
            </div>
        @endforeach
    </div>
</div>
