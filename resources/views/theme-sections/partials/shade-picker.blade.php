{{-- A few of a product's colours to choose from on its card. The chosen one shows its own picture and goes along into the quick view; the basket is not touched here. --}}
@inject('__card', 'App\Services\Theme\ProductCard')
@if ($__card->choice(component: 'shades') === 'pick')
    @php $shades = $__card->shadesToPick(product: $product); @endphp
    @if ($shades['drawn'])
        <div class="lk-pick" role="group" aria-label="{{ translate('shades') }}">
            @foreach ($shades['drawn'] as $shade)
                <button type="button" class="lk-pick__shade" data-lk-shade="{{ $shade['code'] }}" aria-pressed="false" aria-label="{{ $shade['name'] }}" title="{{ $shade['name'] }}"
                        @if ($shade['picture']) data-picture="{{ $shade['picture'] }}" @endif><i style="background:{{ $shade['code'] }}"></i></button>
            @endforeach
            @if ($shades['more'] > 0)
                <button type="button" class="lk-pick__more action-product-quick-view" data-product-id="{{ $product->id }}" aria-label="{{ translate('see_all_shades') }}"><bdi dir="ltr">+{{ $shades['more'] }}</bdi></button>
            @endif
        </div>
    @endif
@endif
