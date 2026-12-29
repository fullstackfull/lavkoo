{{-- What a customer carries with him: a note of money, the card of his points and the ticket a friend gave him. What is switched off is not in the wallet. --}}
<aside class="k-pouch" aria-hidden="true">
    <div class="k-pouch__bag">
        <div class="k-pouch__note" data-k-follows="customer_wallet">
            <span>{{ translate('Customer_Wallet') }}</span>
            <b class="k-num"><bdi>{{ $moneyOfTheShop }}</bdi></b>
        </div>
        <div class="k-pouch__card" data-k-follows="customer_loyalty_point">
            <span>{{ translate('points') }}</span>
            <b><bdi class="k-num" data-k-mirror="loyalty_point_exchange_rate" data-k-empty="—"></bdi> = <bdi class="k-num">{{ $onePieceOfMoney }}</bdi></b>
        </div>
        <div class="k-pouch__ticket" data-k-follows="ref_earning_status">
            <span>{{ translate('from_a_friend') }}</span>
            <b data-k-when="ref_earning_discount_status"><bdi class="k-num"><span data-k-mirror="discount_amount" data-k-empty="0"></span><span data-k-when="discount_type=percentage">%</span><span data-k-when="discount_type=flat">$</span></bdi></b>
        </div>
        <div class="k-pouch__front">
            <x-k.icon name="heart" :size="26" />
            <p>{{ translate('what_a_customer_carries_with_him') }}</p>
        </div>
    </div>
</aside>
