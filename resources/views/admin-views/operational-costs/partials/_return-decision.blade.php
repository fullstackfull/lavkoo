{{-- What came back of one order line and what was decided about it: the decisions made, and the form for the units nobody has decided about.
     Expects $line (ExternalOrderLine), $standing (ReturnDecisionService::standing()), $locations (the active locations of the order's seller) and $canDecide (may this admin decide). $cost, what the units cost, is given only where
     the reader may see costs. --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\OperationalCosts\Returns\ReturnDecisionService')
@php
    $cost ??= null;
    $awaiting = $standing['awaiting'];
    $recording = $awaiting === [] && $standing['canRecordAReturn'];
    $defaultLocation = old('location_id', $line->inventory_location_id);
@endphp
<div class="k-return" data-return-line="{{ $line->id }}">
    <div class="k-return__line">
        <b><bdi>{{ $line->title ?: $line->external_line_id }}</bdi></b>
        <dl>
            <div><dt>{{ translate('SKU') }}:</dt><dd><bdi>{{ $line->sku ?? '—' }}</bdi></dd></div>
            <div><dt>{{ translate('returned') }}:</dt><dd class="k-num">{{ $line->quantity_returned }}</dd></div>
            <div><dt>{{ translate('restocked_units') }}:</dt><dd class="k-num">{{ $standing['decisions']->sum('units_restocked') }}</dd></div>
            <div><dt>{{ translate('written_off_units') }}:</dt><dd class="k-num">{{ $standing['decisions']->sum('units_written_off') }}</dd></div>
            @if ($line->refunded_total !== null)<div><dt>{{ translate('refunded') }}:</dt><dd class="k-num">{{ CostFormat::amount($line->refunded_total, $line->currency) }}</dd></div>@endif
        </dl>
    </div>

    @if ($standing['decisions']->isNotEmpty())
        <ul class="k-return__decided">
            @foreach ($standing['decisions'] as $decision)
                <li>
                    <x-k.icon name="check" :size="15" />
                    <b>{{ translate('decided') }}</b>
                    <span>{{ translate('restocked_units') }}: {{ $decision->units_restocked }}</span>
                    <span>{{ translate('written_off_units') }}: {{ $decision->units_written_off }}</span>
                    @if ($decision->decided_at)<time datetime="{{ $decision->decided_at->toIso8601String() }}">{{ dateForItsReaders($decision->decided_at, 'j M Y, H:i') }}</time>@endif
                    @if ($decision->automatic)<x-k.badge tone="info" :dot="false">{{ translate('automatic') }}</x-k.badge>@endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($awaiting !== [])
        <p class="k-return__awaits">{{ translate('units_awaiting_a_restock_decision') }}: {{ array_sum($awaiting) }}</p>
    @endif

    @if ($canDecide)
        @foreach ($awaiting as $event => $units)
            @include('admin-views.operational-costs.partials._return-decision-form', ['claim' => substr($event, strlen(ReturnDecisionService::CLAIM_PREFIX)), 'token' => null, 'units' => $units, 'restockUnits' => min($units, $standing['restockable']), 'restockable' => $standing['restockable']])
        @endforeach
        @if ($recording)
            @include('admin-views.operational-costs.partials._return-decision-form', ['claim' => null, 'token' => (string) $standing['decidedUnits'], 'units' => null, 'restockUnits' => min(1, $standing['restockable']), 'restockable' => $standing['restockable']])
        @endif
    @endif
</div>
