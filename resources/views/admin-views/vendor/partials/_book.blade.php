{{-- The open book of a shop: one spread for every money it was paid in, never added to one another. Expects `sums`, one row per currency. --}}
<section class="k-tome" data-k-tome aria-label="{{ translate('what_its_sales_brought') }}">
    <div class="k-tome__marks" role="tablist" aria-label="{{ translate('currency') }}" @if ($sums->count() < 2) hidden @endif>
        @foreach ($sums as $sum)
            <button type="button" role="tab" id="k-tome-{{ $loop->index }}" aria-controls="k-tome-page-{{ $loop->index }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @if (!$loop->first) tabindex="-1" @endif><bdi>{{ orderCurrencyCode(order: $sum) }}</bdi></button>
        @endforeach
    </div>
    @foreach ($sums as $sum)
        <div class="k-tome__pages" role="tabpanel" id="k-tome-page-{{ $loop->index }}" aria-labelledby="k-tome-{{ $loop->index }}" @if (!$loop->first) hidden @endif>
            <div class="k-tome__page">
                <h2>{{ translate('what_its_sales_brought') }}</h2>
                <p class="k-num">{{ orderMoney(order: $sum, amount: $sum->order_amount) }}</p>
                <small>{{ translate('sales') }}: <span class="k-num">{{ number_format($sum->sales) }}</span></small>
            </div>
            <dl class="k-tome__page">
                <div class="is-shop"><dt>{{ translate('to_the_shop') }}</dt> <dd class="k-num">{{ orderMoney(order: $sum, amount: $sum->seller_amount) }}</dd></div>
                <div><dt>{{ translate('admin_commission') }}</dt> <dd class="k-num">{{ orderMoney(order: $sum, amount: $sum->admin_commission) }}</dd></div>
                <div><dt>{{ translate('delivery_charge') }}</dt> <dd class="k-num">{{ orderMoney(order: $sum, amount: $sum->delivery_charge) }}</dd></div>
                <div><dt>{{ translate('tax') }}</dt> <dd class="k-num">{{ orderMoney(order: $sum, amount: $sum->tax) }}</dd></div>
            </dl>
        </div>
    @endforeach
</section>
