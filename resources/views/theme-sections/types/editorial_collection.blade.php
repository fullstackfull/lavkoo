{{-- Beside the picture the products stand in rows of two, and a last one alone would leave a hole. --}}
@php $__shown = $s['layout'] === 'side' && count($sliderProducts) > 2 ? $sliderProducts->take(intdiv(count($sliderProducts), 2) * 2) : $sliderProducts; @endphp
<div class="lk-edit is-{{ $s['layout'] }} {{ $s['media_side'] === 'end' ? 'is-reversed' : '' }}">
    <div class="lk-edit__cover ml-reveal {{ $s['image'] ? '' : 'is-bare' }}">
        @if ($s['image'])<div class="lk-edit__media">@include('theme-sections.partials.picture', ['card' => $s, 'section' => $s])</div>@endif
        <div class="lk-edit__words">
            @if ($s['eyebrow'])<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
            @if ($s['title'])<h2>{{ $s['title'] }}</h2>@endif
            @if ($s['subtitle'])<p>{{ $s['subtitle'] }}</p>@endif
            @if ($s['link'] ?: $viewAllUrl)<a class="ml-btn" href="{{ $s['link'] ?: $viewAllUrl }}">{{ $s['button_text'] ?: translate('view_all') }}</a>@endif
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
