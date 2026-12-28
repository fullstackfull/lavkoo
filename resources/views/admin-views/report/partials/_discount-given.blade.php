{{-- What was taken off the products, one line for each currency it was given in. --}}
<section class="k-pane k-codes">
    <header class="k-pane__head"><h2 class="k-title">{{ translate('total_Discount_Given') }}</h2><x-k.icon name="info" :size="15" tabindex="0" data-k-tip="{{ translate('product_wise_discounted_amount_will_be_shown_here') }}" /></header>
    <dl>
        @foreach ($discount_blocks as $block)
            <div>@if (count($discount_blocks) > 1)<dt>{{ orderCurrencyCode(order: $block) }}</dt>@endif<dd dir="ltr">{{ orderMoney(order: $block, amount: $block['statistics']['total_discount']) }}</dd></div>
        @endforeach
    </dl>
</section>
