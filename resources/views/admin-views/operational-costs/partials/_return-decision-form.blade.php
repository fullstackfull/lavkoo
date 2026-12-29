{{-- One return decision: units to put back on the shelf and where, and damaged units to write off. For a claim the channel accepted the two numbers must add up to the units it
     has not had decided ($units); for a return a person records ($claim is null) the token is the number of units already decided on the line, the same for every form opened at the
     same moment, so a double submit and two people recording one parcel are one decision. Expects $line, $locations, $claim, $token, $units, $restockUnits, $restockable (what of the line may still go back: no more than was taken from the stock for it) and $defaultLocation; with $cost (WhatTheUnitsCost, for who may see costs) each way also says what it does to
     the money while one chooses. --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@php $of = $line->id . '-' . ($claim ?? 'manual'); @endphp
<form method="POST" action="{{ route('admin.operational-costs.returns.decide', $line->id) }}" class="k-return__form" data-return-form @if ($units !== null) data-k-return-of="{{ $units }}" @endif
      @if ($cost['each'] ?? null) data-k-each="{{ $cost['each']->toScale(6) }}" data-k-money="{{ $cost['currency'] }}" @endif>@csrf
    @if ($claim !== null)<input type="hidden" name="claim" value="{{ $claim }}">@else<input type="hidden" name="token" value="{{ $token }}">@endif
    <p class="k-return__asked">
        <b>{{ $claim !== null ? translate('return_accepted_by_the_channel') : translate('return_received') }}</b>
        @if ($units !== null)<span>{{ translate('units') }}: {{ $units }}</span>@endif
        <span class="k-return__units" data-k-return-units aria-hidden="true"></span>
    </p>
    <label class="k-return__way is-kept" for="restock-{{ $of }}">
        <x-k.icon name="warehouse" :size="20" /><span>{{ translate('units_to_put_back_on_the_shelf') }}@if ($cost['each'] ?? null)<small>{{ translate('goes_back_into_stock') }}: <b class="k-num" data-k-goes="kept">{{ CostFormat::amount($cost['each']->times($restockUnits), $cost['currency']) }}</b></small>@endif
            @if ($restockable < ($units ?? 1))<small>{{ translate('can_be_put_back_from_here') }}: <b class="k-num">{{ $restockable }}</b></small>@endif</span>
        <input class="k-input" type="number" min="0" max="{{ $restockable }}" step="1" inputmode="numeric" id="restock-{{ $of }}" name="units_restocked" value="{{ $restockUnits }}" required>
    </label>
    <label class="k-return__way is-gone" for="writeoff-{{ $of }}">
        <x-k.icon name="trash" :size="20" /><span>{{ translate('damaged_units_to_write_off') }}@if ($cost['each'] ?? null)<small>{{ translate('stays_in_the_profit_as_a_cost') }}: <b class="k-num" data-k-goes="gone">{{ CostFormat::amount('0', $cost['currency']) }}</b></small>@endif</span>
        <input class="k-input" type="number" min="0" step="1" inputmode="numeric" id="writeoff-{{ $of }}" name="units_written_off" value="{{ $restockable < ($units ?? 1) ? '' : 0 }}" required>
    </label>
    <x-k.field class="k-return__where" :label="translate('put_back_at')" for="location-{{ $of }}">
        <select class="k-select" id="location-{{ $of }}" name="location_id">
            <option value="">—</option>
            @foreach ($locations->where('seller_id', $line->order?->seller_id ?? 0) as $location)
                <option value="{{ $location->id }}" @selected((int) $defaultLocation === (int) $location->id)>{{ $location->name }}</option>
            @endforeach
        </select>
    </x-k.field>
    <x-k.field class="k-return__note" :label="translate('note')" for="note-{{ $of }}">
        <input class="k-input" id="note-{{ $of }}" name="note" maxlength="500">
    </x-k.field>
    <button class="k-btn k-btn--primary" type="submit">{{ translate('record_the_return_decision') }}</button>
</form>
