{{-- What was taken off the products, one line for each currency it was given in. --}}
@php
    use App\Services\Reports\MoneyOnThePage;
    use App\Services\Storefront\StorefrontChoice;
@endphp
<section class="k-pane k-codes">
    <header class="k-pane__head"><h2 class="k-title">{{ translate('total_Discount_Given') }}</h2><x-k.icon name="info" :size="15" tabindex="0" data-k-tip="{{ translate('product_wise_discounted_amount_will_be_shown_here') }}" /></header>
    <dl>
        @foreach ($discount_blocks as $block)
            @php([$countries, $sum] = [array_filter(MoneyOnThePage::countriesOf(countedIn: $block), StorefrontChoice::isTold(...)), orderMoney(order: $block, amount: $block['statistics']['total_discount'])])
            <div>
                @if (count($discount_blocks) > 1)
                    <dt{!! $countries && str_contains($sum, orderCurrencyCode(order: $block)) ? ' class="visually-hidden"' : '' !!}>{{ orderCurrencyCode(order: $block) }}</dt>
                    @if ($countries)<dd class="k-codes__of">@foreach ($countries as $country)<span><x-k.flag :market="$country" :size="20" /> {{ StorefrontChoice::nameOf(country: $country) }}</span>@endforeach</dd>@endif
                @endif
                <dd dir="ltr">{{ $sum }}</dd>
            </div>
        @endforeach
    </dl>
</section>
