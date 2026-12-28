@php
    $unitsLeft = $movement->balance_after;
    $signs = ['adjustment' => 'scale', 'receipt' => 'catalog', 'sale' => 'orders', 'return' => 'repeat', 'transfer' => 'route'];
    $told = array_filter([$movement->reason ? translate($movement->reason) : null, $movement->note ? translateIfKnown($movement->note) : null]);
@endphp
<li @class(['k-entry', 'is-in' => $movement->qty_change > 0, 'is-by-hand' => $movement->type === 'adjustment'])>
    <time class="k-num">{{ $movement->created_at?->format('H:i') }}</time>
    @include('admin-views.marketplace.partials.supply._goods', ['one' => $goods[$movement->product_id] ?? null, 'number' => $movement->product_id])
    <span class="k-entry__why">
        <b><x-k.icon :name="$signs[$movement->type] ?? 'catalog'" :size="16" />{{ translate($movement->type) }}</b>
        @if ($told !== [])<span>@foreach ($told as $said)<bdi>{{ $said }}</bdi>@endforeach</span>@elseif ($movement->reference_type === 'order')<span>{{ translate('order') }}: <span class="k-num">{{ $movement->reference_id }}</span></span>@endif
    </span>
    <span class="k-entry__change k-num" dir="ltr">{{ ['−', '', '+'][($movement->qty_change <=> 0) + 1] }}{{ number_format(abs($movement->qty_change)) }}</span>
    <span class="k-entry__left"><small>{{ translate('balance') }}</small><b class="k-num">{{ $unitsLeft === null ? '—' : number_format($unitsLeft) }}</b></span>
</li>
