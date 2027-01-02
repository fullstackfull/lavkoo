{{-- One kind that runs out: what is there, how it sells, how long it lasts against the road of a delivery, and the number with its reasons. $i is its place in the form, or null where nothing can be ticked; $was what was sent back. --}}
@use('App\Services\Marketplace\Buying\Advice')
@use('App\Services\Marketplace\Buying\SheetOfWhatToOrder')
@php
    $delivery = $kind->deliveryDays ?? $rule->deliveryDays();
    $whole = max(1, $delivery + $rule->reserveDays() + $rule->coverDays());
    $lasts = min(1, ($advice->daysLeft ?? 0) / $whole);
    $comes = $advice->perDay ? min(1 - $lasts, $kind->held() / $advice->perDay / $whole) : 0;
    $of = $terms[$kind->productId] ?? collect();
    $supplierId = (int) ($was['supplier_id'] ?? $kind->supplierId);
    $currency = $money[$supplierId] ?? null;
    $isCostTheirs = $kind->lastCost !== null && $kind->lastCostMoney === $currency && $currency !== null;
    $places = $standsIn[$kind->productId] ?? collect();
    $says = ['too_little' => translate('too_little_to_go_on'), 'would_expire' => translate('it_would_expire')][$advice->says] ?? null;
@endphp
<li class="k-need" @if ($i !== null) data-k-need @endif>
    @if ($i !== null)
        <input type="hidden" name="lines[{{ $i }}][product_id]" value="{{ $kind->productId }}">
        <input type="hidden" name="lines[{{ $i }}][variant]" value="{{ $kind->variant }}">
        <input type="hidden" name="lines[{{ $i }}][held]" value="{{ $kind->held() }}">
        <input type="hidden" name="lines[{{ $i }}][money]" value="{{ $currency }}" data-k-money>
        <input type="checkbox" class="k-tick k-need__tick" name="lines[{{ $i }}][take]" value="1" @checked($was['take'] ?? false) aria-label="{{ translate('order_it') }}: {{ $one['name'] ?? '#' . $kind->productId }} {{ $kind->variant }}">
    @endif
    <div class="k-need__what">
        @include('admin-views.marketplace.partials.supply._goods', ['number' => $kind->productId, 'beside' => $kind->variant ?: null])
        @if ($places->count() > 1)<p class="k-need__places">@foreach ($places as $place)<span><bdi>{{ $place->warehouse }}</bdi>: <b class="k-num">{{ number_format($place->quantity) }}</b></span>@endforeach</p>@endif
    </div>
    <dl class="k-need__have">
        <div><dt>{{ translate('in_stock') }}</dt><dd class="k-num">{{ number_format($kind->stock) }}</dd></div>
        <div><dt>{{ translate('kept_by_open_orders') }}</dt><dd class="k-num">{{ number_format($kind->keptByOrders) }}</dd></div>
        <div><dt>{{ translate('on_its_way') }}</dt><dd class="k-num">{{ number_format($kind->coming) }}</dd></div>
        @if ($kind->drafted)<div><dt>{{ translate('in_drafts') }}</dt><dd class="k-num">{{ number_format($kind->drafted) }}</dd></div>@endif
        <div><dt>{{ translate('sold_a_day_in_30_days') }}</dt><dd class="k-num">{{ SheetOfWhatToOrder::aDay(sold: $kind->sold30, days: $kind->days30) }}</dd></div>
        <div><dt>{{ translate('sold_a_day_in_90_days') }}</dt><dd class="k-num">{{ SheetOfWhatToOrder::aDay(sold: $kind->sold90, days: $kind->days90) }}</dd></div>
    </dl>
    <div class="k-need__lasts">
        @if ($advice->daysLeft === null)
            <strong>{{ $says }}</strong>
        @else
            <strong>{{ $advice->daysLeft < 1 ? translate('gone_today') : translate('it_lasts') . ' ' . countOf(of: 'day', count: $advice->daysLeft) }}</strong>
            <span class="k-need__road" aria-hidden="true" style="--k-lasts:{{ round($lasts, 4) }};--k-comes:{{ round($comes, 4) }};--k-arrives:{{ round($delivery / $whole, 4) }}"><i></i><u></u></span>
            <small>{{ translate('a_delivery_takes') }} {{ countOf(of: 'day', count: $delivery) }}</small>
        @endif
    </div>
    <div class="k-need__order">
        @if ($i === null)
            @if ($advice->says === Advice::WOULD_EXPIRE)<strong>{{ $says }}</strong>@endif
        @else
            <label class="k-need__number"><span>{{ translate('how_many_to_order') }}</span><input type="number" name="lines[{{ $i }}][quantity]" class="form-control" min="1" inputmode="numeric" value="{{ $was['quantity'] ?? $advice->number }}"></label>
            <label class="k-need__cost"><span>{{ translate('one_costs') }}</span><span class="k-unit"><input type="number" name="lines[{{ $i }}][cost]" class="form-control" min="0" step="any" inputmode="decimal" value="{{ $was['cost'] ?? ($isCostTheirs ? $kind->lastCost : '') }}" data-k-cost><b class="k-unit__of" data-k-money-said>{{ $currency ?? '—' }}</b></span></label>
            <label class="k-need__from"><span>{{ translate('from') }}</span>
                <select name="lines[{{ $i }}][supplier_id]" class="form-control" data-k-from>
                    <option value="">{{ translate('choose_a_supplier') }}</option>
                    @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected($supplierId === $supplier->id)>{{ $supplier->name }}</option>@endforeach
                </select>
            </label>
        @endif
        @if ($kind->lastCost !== null)<small>{{ translate('last_cost') }}: {{ amountWithCode(amount: $kind->lastCost, currencyCode: $kind->lastCostMoney) }}</small>@endif
    </div>
    <div class="k-need__why">
        <details @if ($i === null) open @endif>
            <summary>{{ translate($i === null ? 'why_no_number' : 'why_this_number') }}</summary>
            <ul>@foreach ($advice->inWords() as $sentence)<li>{{ $sentence }}</li>@endforeach</ul>
        </details>
        <button type="button" class="k-link" data-bs-toggle="offcanvas" data-bs-target="#buying-terms" data-k-terms="{{ json_encode(['product' => $kind->productId, 'name' => $one['name'] ?? '#' . $kind->productId, 'supplier' => $kind->supplierId, 'of' => $of->keyBy('supplier_id')->map->only(['smallest_order', 'carton_of', 'is_usual'])]) }}">{{ translate('carton_and_smallest_order') }}</button>
    </div>
</li>
