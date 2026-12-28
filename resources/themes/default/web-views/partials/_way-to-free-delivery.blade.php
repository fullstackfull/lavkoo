{{-- How far a basket is from free delivery: a van on its way to the door. $status: what OrderManager::getFreeDeliveryOrderAmountArray() answers; the scripts write a new sum and move the van. $whose: whose delivery it is, where the goods of several shops lie together. --}}
@php($isFree = $status['amount_need'] <= 0)
@php($share = $isFree ? 100 : ($status['amount_need'] >= $status['amount'] ? 0 : (int) $status['percentage']))
<div class="lk-freight {{ $isFree ? 'is-there' : '' }}" data-lk-freight="{{ $status['cart_id'] }}" style="--way:{{ $share }}">
    @if ($whose ?? null)<p class="lk-freight__shop"><bdi>{{ $whose }}</bdi></p>@endif
    <p class="amount-fill-up lk-freight__there">{{ translate('you_Get_Free_Delivery_Bonus') }}</p>
    <p class="amount-need-to-fill-up lk-freight__on">{{ translate('left_until_free_delivery') }}: <bdi class="free_delivery_amount_need need-for-free-delivery" data-lk-sum="freight-{{ $status['cart_id'] }}">{{ webCurrencyConverter(amount: max(0, $status['amount_need'])) }}</bdi></p>
    <div class="lk-freight__road" role="progressbar" aria-label="{{ translate('free_delivery') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $share }}">
        <span class="lk-freight__gone"></span><span class="lk-freight__van"><x-lk.scene name="van" :height="40" /></span><span class="lk-freight__door"><x-lk.icon name="home" /></span>
    </div>
</div>
