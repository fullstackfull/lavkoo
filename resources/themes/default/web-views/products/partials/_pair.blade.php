{{-- The product and what goes with it, one total and one button. Each is put in the basket by the request its own page sends, one after the other. --}}
<section class="lk-pair" @include('system-partials._counted-part', ['part' => 'bought-together']) aria-labelledby="lk-pair-title" data-lk-pair>
    <h2 class="lk-said-over" id="lk-pair-title">{{ translate('frequently_bought_together') }}</h2>

    <ul class="lk-pair__pictures" aria-hidden="true">
        @foreach ($pair as $item)
            <li><span class="lk-arch"><img {{ sizedPicture(getStorageImages(path: $item['product']->thumbnail_full_url, type: 'product'), sizes: '180px') }} alt="" loading="lazy" width="180" height="225"></span></li>
        @endforeach
    </ul>

    <ul class="lk-pair__list">
        @foreach ($pair as $item)
            @php($__id = 'lk-pair-' . $item['product']->id)
            <li class="lk-pair__item" data-lk-pair-item data-id="{{ $item['product']->id }}" data-quantity="{{ $item['quantity'] }}">
                @if ($loop->first)
                    <span class="lk-pair__this">{{ translate('this_product') }}</span>
                @else
                    <input type="checkbox" class="lk-pair__tick" id="{{ $__id }}" checked>
                @endif
                <div class="lk-pair__words">
                    @if ($loop->first)
                        <b class="lk-pair__name" dir="auto">{{ $item['product']->name }}</b>
                    @else
                        <label class="lk-pair__name" dir="auto" for="{{ $__id }}">{{ $item['product']->name }}</label>
                    @endif
                    @if ($item['shades'] !== [] || $item['options'] !== [])
                        <div class="lk-pair__choices">
                            @if ($item['shades'] !== [])
                                <select name="color" aria-label="{{ translate('color') }}">
                                    @foreach ($item['shades'] as $code => $name)
                                        <option value="{{ $code }}" @selected($item['chosen']['color'] === $code)>&#x2068;{{ $name ?: $code }}&#x2069;</option>
                                    @endforeach
                                </select>
                            @endif
                            @foreach ($item['options'] as $choice)
                                <select name="{{ $choice['name'] }}" aria-label="{{ $choice['title'] }}">
                                    @foreach ($choice['options'] as $option)
                                        <option value="{{ $option }}" @selected($item['chosen'][$choice['name']] === $option)>&#x2068;{{ $option }}&#x2069;</option>
                                    @endforeach
                                </select>
                            @endforeach
                        </div>
                    @endif
                </div>
                <span class="lk-pair__price"><b></b>@if ($item['quantity'] > 1)<small><bdi dir="ltr">&times; {{ $item['quantity'] }}</bdi></small>@endif<small class="lk-pair__gone" hidden>{{ translate('out_of_stock') }}</small></span>
                <script type="application/json">@json($item['told'])</script>
            </li>
        @endforeach
    </ul>

    <footer class="lk-pair__foot">
        <span class="lk-pair__total" aria-live="polite">{{ translate('total') }} <b data-lk-pair-total></b></span>
        <button type="button" class="lk-btn is-main" data-lk-pair-add><x-lk.icon name="cart" />{{ translate('add_them_to_the_cart') }}</button>
    </footer>
    <p class="lk-pair__said" role="status" data-lk-pair-said data-failed="{{ translate('this_was_not_added') }}" data-retry="{{ translate('the_connection_was_lost_please_try_again') }}"></p>
</section>
