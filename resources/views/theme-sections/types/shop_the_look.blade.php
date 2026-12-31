@use('App\Services\Theme\Studio\PictureSizes')
{{-- One photograph with lamps on what can be bought in it. A lamp puts its product on a plate at the foot of the photograph; without the script it leads to the product. The frame
     has the shape of the photograph, so a lamp stands on what it was put on. --}}
@php $size = PictureSizes::of($s['image'] ?? null); @endphp
<div class="lk-look {{ $s['media_side'] === 'end' ? 'is-reversed' : '' }}">
    <div class="lk-look__media ml-reveal" data-lk-look @if ($size) style="--lk-shape:{{ $size['width'] }} / {{ $size['height'] }}" @endif>
        @include('theme-sections.partials.picture', ['card' => $s, 'section' => $s])
        @if ($s['show_points'])
            @foreach ($rawBlocks as $point)
                @php $product = $picked->firstWhere('id', (int) $point['settings']['product_id']); @endphp
                @continue(!$product || empty($point['settings']['point']))
                @php [$left, $top] = explode(',', $point['settings']['point']); @endphp
                <a class="lk-look__point" style="left:{{ (int) $left }}%;top:{{ (int) $top }}%" href="{{ route('product', $product->slug) }}" data-lk-lamp="{{ $sectionKey }}-lamp-{{ $loop->index }}" aria-label="{{ $product->name }}"></a>
            @endforeach
            @foreach ($rawBlocks as $point)
                @php $product = $picked->firstWhere('id', (int) $point['settings']['product_id']); @endphp
                @continue(!$product || empty($point['settings']['point']))
                <div class="lk-look__plate" id="{{ $sectionKey }}-lamp-{{ $loop->index }}" hidden>
                    <img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '72px') }} alt="" width="72" height="90" loading="lazy" decoding="async">
                    <a href="{{ route('product', $product->slug) }}"><b>{{ Str::limit($product->name, 70) }}</b><x-lk.price :now="getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string')" size="small" /></a>
                    <button type="button" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
                </div>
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
