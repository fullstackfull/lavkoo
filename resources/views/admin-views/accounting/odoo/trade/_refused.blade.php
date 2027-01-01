<div class="k-leaflet__do">
    <form method="POST" action="{{ route('admin.accounting.odoo.trade.again', ['question' => $question->id] + $of) }}">
        @csrf
        <input type="hidden" name="seen" value="{{ $question->fingerprint }}">
        <button class="k-btn k-btn--secondary k-btn--sm" type="submit"><x-k.icon name="refresh" :size="16" />{{ translate('odoo_trade_look_again') }}</button>
    </form>
</div>
