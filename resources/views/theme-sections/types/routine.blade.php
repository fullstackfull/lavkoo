@include('theme-sections.partials.heading')
<ol class="lk-steps lk-items is-{{ $s['style'] }} {{ $s['show_numbers'] ? 'is-numbered' : '' }}">
    @foreach ($rawBlocks as $step)
        @php $product = $picked->firstWhere('id', (int) ($step['settings']['product_id'] ?? 0)); @endphp
        <li class="lk-step ml-reveal" data-delay="{{ $loop->index % 6 }}">
            @if (!empty($step['settings']['image']))
                <div class="lk-step__media">@include('theme-sections.partials.picture', ['card' => $step['settings'], 'section' => $s])</div>
            @endif
            <h3>{{ $step['settings']['title'] }}</h3>
            @if (!empty($step['settings']['body']))<p>{{ $step['settings']['body'] }}</p>@endif
            @if ($product)
                @if ($s['add_to_cart'])
                    @include('theme-sections.partials.product-card', ['product' => $product, 'addToCart' => true, 'wishlisted' => $__wishlisted])
                @else
                    <a class="lk-step__product" href="{{ route('product', $product->slug) }}">
                        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'product') }}" alt="" loading="lazy" width="56" height="56">
                        <span>{{ Str::limit($product->name, 60) }}</span>
                    </a>
                @endif
            @endif
        </li>
    @endforeach
</ol>
