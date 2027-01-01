@php
    use App\Models\Warehouse;
    use App\Services\Localization\LanguageOfAFolder;
    use App\Services\Storefront\StorefrontChoice;

    $isOpen = $warehouse->status !== Warehouse::STATUS_INACTIVE;
    $house = $street['houses'][$warehouse->id];
    $here = $breakdown === null ? null : ($breakdown['by_warehouse'][$warehouse->id] ?? 0);
@endphp
<li @class(['k-house', 'is-shut' => ! $isOpen, 'is-first' => $warehouse->is_default, 'is-asked' => $here !== null, 'has-some' => (int) $here > 0])>
    <div class="k-house__front" aria-hidden="true">
        <svg viewBox="0 0 200 172" width="200" height="172">
            <path class="k-house__walls" d="M8 172V66q0-7 6-10L94 13q6-3 12 0l80 43q6 3 6 10v106Z" />
            <path class="k-house__inside" d="M22 172V84q0-7 7-7h142q7 0 7 7v88Z" />
            <circle class="k-house__lamp" cx="100" cy="46" r="8" />
            @foreach ([172, 141, 110] as $floor => $y)
                @if ($floor)<path class="k-house__shelf" d="M22 {{ $y }}h156" />@endif
                @for ($place = $floor * 6; $place < min($house['boxes'], ($floor + 1) * 6); $place++)
                    <g class="k-house__box" transform="translate({{ 29 + ($place % 6) * 24.4 }} {{ $y - 21 }})"><rect width="20" height="20" rx="2.5" /><path d="M10 0v7M0 7.5h20" /></g>
                @endfor
            @endforeach
            @if (! $isOpen)<path class="k-house__shutter" d="M22 172V84q0-7 7-7h142q7 0 7 7v88Z" /><path class="k-house__slats" d="M22 92h156M22 107h156M22 122h156M22 137h156M22 152h156" />@endif
        </svg>
        @if ($here !== null)<b class="k-house__here k-num">{{ number_format($here) }}</b>@endif
    </div>
    <h3 class="k-house__name"><bdi>{{ $warehouse->name }}</bdi></h3>
    <p class="k-house__what">
        <span>{{ translate('units') }}: <b class="k-num">{{ number_format($house['units']) }}</b></span>
        <span>{{ translate('products') }}: <b class="k-num">{{ number_format($house['kinds']) }}</b></span>
    </p>
    <p class="k-house__more">
        @if ($warehouse->seller_id)<bdi>{{ $shops[$warehouse->seller_id] ?? translate('vendor') }}</bdi>@endif
        @if ($warehouse->is_default)<span class="k-house__default">{{ translate('default_warehouse') }}</span>@endif
        @unless ($isOpen)<span>{{ translate('closed_for_now') }}</span>@endunless
        @if ($warehouse->code)<span class="k-num">{{ $warehouse->code }}</span>@endif
        @if ($countries !== [] && $warehouse->standsIn)<bdi>{{ LanguageOfAFolder::isArabic(app()->getLocale()) ? $warehouse->standsIn->name_ar : $warehouse->standsIn->name_en }}</bdi>@endif
        @if ($warehouse->address)<bdi>{{ $warehouse->address }}</bdi>@endif
    </p>
    @if (array_filter($house['markets'], StorefrontChoice::isTold(...)) !== [])
        <p class="k-house__for" id="house-{{ $warehouse->id }}-for">{{ translate('its_goods_are_sold_in') }}</p>
        <ul class="k-house__markets" aria-labelledby="house-{{ $warehouse->id }}-for">
            @foreach ($house['markets'] as $market)
                <li><x-k.flag :market="$market" :size="18" />{{ StorefrontChoice::nameOf(country: $market) }}</li>
            @endforeach
        </ul>
    @endif
</li>
