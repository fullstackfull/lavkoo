{{-- The steps of a routine along one line, each lit by its lamp: beside each other (cards) or one under the other (timeline). --}}
@include('theme-sections.partials.heading')
<ol class="lk-steps lk-items is-{{ $s['style'] }} {{ $s['show_numbers'] ? 'is-numbered' : '' }}">
    @foreach ($rawBlocks as $step)
        @php $product = $picked->firstWhere('id', (int) ($step['settings']['product_id'] ?? 0)); @endphp
        <li class="lk-step ml-reveal {{ empty($step['settings']['image']) ? '' : 'has-photo' }}" data-delay="{{ $loop->index % 6 }}">
            @if (!empty($step['settings']['image']))
                <div class="lk-step__media">@include('theme-sections.partials.picture', ['card' => $step['settings'], 'section' => $s])</div>
            @endif
            <div class="lk-step__said"><h3>{{ $step['settings']['title'] }}</h3>
            @if (!empty($step['settings']['body']))<p>{{ $step['settings']['body'] }}</p>@endif</div>
            @if ($product)
                @if ($s['add_to_cart'])
                    @include('theme-sections.partials.product-card', ['product' => $product, 'addToCart' => true, 'wishlisted' => $__wishlisted])
                @else
                    <a class="lk-step__product" href="{{ route('product', $product->slug) }}">
                        <img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '56px') }} alt="" loading="lazy" width="56" height="56">
                        <span>{{ Str::limit($product->name, 60) }}</span><x-lk.icon name="chevron-end" directional />
                    </a>
                @endif
            @endif
        </li>
    @endforeach
</ol>
