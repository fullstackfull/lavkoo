{{-- What a product comes in: its shades as they are, its files and its sizes. `at` stands before every id, so that the page, the bar at its foot and the window over a list each choose their own. --}}
@php
    $colors = json_decode($product->colors ?? '[]') ?: [];
    $chosen = $chosenColor ?? ($colors[0] ?? null);
    $fileIndex = 0;
    $called = app(\App\Services\Theme\ProductChoices::class)->namesOfKinds(product: $product);
@endphp
@if (count($colors) > 0)
    <div class="lk-kind" role="radiogroup" aria-label="{{ translate('color') }}">
        <p class="lk-kind__head">{{ translate('color') }} <b data-lk-picked="color" @if ($listsShades) data-lk-shade-name @endif><bdi>{{ getColorNameByCode(code: $chosen) }}</bdi></b> <small data-lk-gone hidden>{{ translate('out_of_stock') }}</small></p>
        <div @class(['lk-kind__line', 'lk-shade-line' => $listsShades])>
            <ul class="lk-pans">
                @foreach ($colors as $color)
                    @php($id = str_replace(' ', '', $product->id . '-color-' . str_replace('#', '', $color)))
                    <li>
                        <input type="radio" id="{{ $at }}{{ $id }}" name="color" value="{{ $color }}" @checked($color === $chosen)>
                        <label class="lk-pan focus-preview-image-by-color" for="{{ $at }}{{ $id }}" style="--shade:{{ $color }}" data-key="{{ str_replace('#', '', $color) }}" data-title="{{ getColorNameByCode(code: $color) }}" data-lk-tip="{{ getColorNameByCode(code: $color) }}"><span class="lk-unseen">{{ getColorNameByCode(code: $color) }} <span data-lk-gone hidden>{{ translate('out_of_stock') }}</span></span></label>
                    </li>
                @endforeach
            </ul>
            @if ($listsShades)
                @include('web-views.products.partials._more-shades', ['product' => $product])
            @endif
        </div>
    </div>
@endif

@if ($product['product_type'] == 'digital' && $product['digital_product_file_types'] && count($product['digital_product_file_types']) > 0 && $product['digital_product_extensions'])
    @foreach ($product['digital_product_extensions'] as $extensionKey => $extensionGroup)
        @if (count($extensionGroup) > 0)
            <div class="lk-kind" role="radiogroup" aria-label="{{ translate($extensionKey) }}">
                <p class="lk-kind__head">{{ translate($extensionKey) }}</p>
                <div class="lk-sizes">
                    @foreach ($extensionGroup as $extension)
                        <span class="lk-size">
                            <input type="radio" id="{{ $at }}extension_{{ str_replace(' ', '-', $extension) }}" name="variant_key" value="{{ $extensionKey . '-' . preg_replace('/\s+/', '-', $extension) }}" @checked($fileIndex === 0)>
                            <label for="{{ $at }}extension_{{ str_replace(' ', '-', $extension) }}"><bdi>{{ $extension }}</bdi></label>
                        </span>
                        @php($fileIndex++)
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach
@endif

@foreach (json_decode($product->choice_options ?? '[]') ?: [] as $choice)
    <div class="lk-kind" role="radiogroup" aria-label="{{ $called[$choice->name] }}">
        <p class="lk-kind__head"><bdi>{{ $called[$choice->name] }}</bdi></p>
        <div class="lk-sizes">
            @foreach ($choice->options as $option)
                @php($id = str_replace(' ', '', $choice->name . '-' . $option))
                <span class="lk-size">
                    <input type="radio" id="{{ $at }}{{ $id }}" name="{{ $choice->name }}" value="{{ $option }}" @checked($loop->first)>
                    <label for="{{ $at }}{{ $id }}"><bdi>{{ $option }}</bdi>@if ($pricesOptions) <small class="lk-costs" data-lk-costs></small>@endif <small class="lk-size__gone" data-lk-gone hidden>{{ translate('out_of_stock') }}</small></label>
                </span>
            @endforeach
        </div>
    </div>
@endforeach
