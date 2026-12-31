{{-- What the field of the header finds while one writes: products one goes to, then everything there is for the word. Nothing found says so and shows the ways on. Expects $products, $unmatchedTerms and $people, the people and shops of that name. --}}
@php($__word = is_string(request('name')) ? trim(request('name')) : '')
@if (($people ?? collect())->isNotEmpty())
    <ul class="lk-found">
        @foreach ($people as $__one)
            <li><a href="{{ $__one['url'] }}"><img src="{{ $__one['avatar'] ?? $__one['cover'] ?? dynamicAsset(path: 'public/assets/lavkoo/placeholders/none.svg') }}" alt="" width="52" height="60" decoding="async"><span class="lk-found__said"><b dir="auto">{{ $__one['name'] }}</b>@if ($__one['type_name'])<small>{{ $__one['type_name'] }}</small>@endif</span></a></li>
        @endforeach
    </ul>
@endif
@if (count($products ?: []) > 0)
    <ul class="lk-found" role="listbox" aria-label="{{ translate('products') }}">
        @foreach ($products as $product)
            @php($__now = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value'))
            <li role="option" aria-selected="false" id="lk-found-{{ $loop->index }}">
                <a class="search-result-product" href="{{ route('product', $product['slug']) }}" data-product-name="{{ $product['name'] }}">
                    <img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '52px') }} alt="" width="52" height="60" decoding="async">
                    <span class="lk-found__said"><b dir="auto">{{ $product['name'] }}</b>@if ($product->brand?->name)<small dir="auto">{{ $product->brand->name }}</small>@endif</span>
                    <x-lk.price size="small" :now="getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string')" :before="$__now < $product['unit_price'] ? webCurrencyConverter(amount: $product['unit_price']) : null" />
                </a>
            </li>
        @endforeach
    </ul>
    <button type="submit" class="lk-found__all"><x-lk.icon name="search" /><span>{{ strtr(translate('all_that_was_found_for_a_word'), [':word' => $__word]) }}</span></button>
@elseif (($people ?? collect())->isEmpty())
    <div class="lk-found__none">
        <p><b>{{ strtr(translate('nothing_was_found_for_a_word'), [':word' => $__word]) }}</b></p>
        @if (count($unmatchedTerms ?? []) > 0 && $unmatchedTerms !== [$__word])<p>{{ strtr(translate('these_words_found_nothing'), [':words' => implode(' ', array_map(static fn (string $term): string => '«' . $term . '»', $unmatchedTerms))]) }}</p>@endif
        <a href="{{ route('categories') }}">{{ translate('all_categories') }}</a>
    </div>
@endif
