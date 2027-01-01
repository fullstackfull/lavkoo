@use('App\Services\Odoo\Trade\Questions\TradeWords')
@php $say = static fn (string $field, mixed $value): string => $value === null || $value === '' ? translate('odoo_trade_nothing_there') : (string) ($field === 'category' ? $categories[$value] ?? $value : $value); @endphp
<form class="k-leaflet__do" method="POST" action="{{ route('admin.accounting.odoo.trade.choose', ['question' => $question->id] + $of) }}">
    @csrf
    <input type="hidden" name="seen" value="{{ $question->fingerprint }}">
    @foreach ((array) ($question->details['fields'] ?? []) as $field => $seen)
        <div role="radiogroup" aria-labelledby="asked-{{ $question->id }}-{{ $field }}">
            <h3 id="asked-{{ $question->id }}-{{ $field }}">{{ TradeWords::field($field) }}</h3>
            @foreach (['shop' => translate('odoo_trade_in_the_shop'), 'odoo' => translate('odoo_trade_in_odoo')] as $side => $name)
                <label class="k-row"><input type="radio" name="sides[{{ $field }}]" value="{{ $side }}" required><span>{{ $name }}: <b><bdi>{{ $say($field, $seen[$side] ?? null) }}</bdi></b></span></label>
            @endforeach
        </div>
    @endforeach
    <div><button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('odoo_trade_save_choice') }}</button></div>
</form>
