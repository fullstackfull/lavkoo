{{-- Which offer stands first, in words, and in the order the administration gives them. Expects $rule. --}}
<section class="k-pane k-first" aria-labelledby="k-first-name">
    <div class="k-first__said">
        <h2 id="k-first-name">{{ translate('which_offer_stands_first') }}</h2>
        <p>{{ translate('no_seller_can_pay_for_a_place') }}</p>
    </div>
    <ol class="k-first__steps">
        <li><b>{{ translate('it_can_be_bought_now') }}</b><small>{{ translate('in_stock_the_shop_is_open_and_it_is_sold_in_the_country_of_the_customer') }}</small></li>
        @foreach ($rule as $place => $what)
            <li>
                <b>{{ translate('card_order_' . $what) }}</b>
                <small>{{ translate('card_order_says_' . $what) }}</small>
                @if ($place > 0)
                    <form method="post" action="{{ route('admin.product-cards.order') }}">
                        @csrf
                        @php
                            $earlier = $rule;
                            [$earlier[$place - 1], $earlier[$place]] = [$earlier[$place], $earlier[$place - 1]];
                        @endphp
                        @foreach ($earlier as $one)<input type="hidden" name="order[]" value="{{ $one }}">@endforeach
                        <button type="submit" class="k-round k-round--small" aria-label="{{ translate('let_it_count_earlier') }}: {{ translate('card_order_' . $what) }}" data-k-tip="{{ translate('let_it_count_earlier') }}"><x-k.icon name="arrow-end" :size="16" class="k-first__earlier" /></button>
                    </form>
                @endif
            </li>
        @endforeach
    </ol>
</section>
