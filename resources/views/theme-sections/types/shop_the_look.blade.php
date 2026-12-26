<div class="lk-look {{ $s['media_side'] === 'end' ? 'is-reversed' : '' }}">
    <div class="lk-look__media ml-reveal">
        @include('theme-sections.partials.picture', ['card' => $s, 'section' => $s])
        @if ($s['show_points'])
            @foreach ($rawBlocks as $point)
                @php $product = $picked->firstWhere('id', (int) $point['settings']['product_id']); @endphp
                @continue(!$product || empty($point['settings']['point']))
                @php [$left, $top] = explode(',', $point['settings']['point']); @endphp
                <a class="lk-look__point" style="left:{{ (int) $left }}%;top:{{ (int) $top }}%" href="{{ route('product', $product->slug) }}" aria-label="{{ $product->name }}"><span>{{ Str::limit($product->name, 40) }}</span></a>
            @endforeach
        @endif
    </div>
    <div>
        @include('theme-sections.partials.heading')
        <div class="lk-look__products lk-items">
            @foreach ($picked as $product)
                @include('theme-sections.partials.product-card', ['product' => $product, 'addToCart' => (bool) $s['add_to_cart'], 'wishlisted' => $__wishlisted])
            @endforeach
        </div>
    </div>
</div>
