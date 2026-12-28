{{-- One kind of cost as a vial of the same rack: as full as the kind is heavy beside the heaviest, solid as far as it is settled, hatched where the real charge is still awaited.
     Expects $step (CostStep), $heaviest (Money), $kinds (labels), $isOpen (bool), $turn (int) and $currency. --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\OperationalCosts\Reports\CostStep')
<button type="button" class="k-vial{{ $step->key === 'returns' ? ' is-back' : '' }}" data-k-vial aria-controls="kind-{{ $step->key }}" aria-pressed="{{ $isOpen ? 'true' : 'false' }}"
        style="--k-full:{{ CostStep::share(part: $step->estimated, whole: $heaviest) }};--k-sure:{{ $step->settledShare() }};--k-turn:{{ $turn }}">
    <span class="k-vial__glass" aria-hidden="true"><span class="k-vial__fill"><i></i></span></span>
    <span class="k-vial__name">{{ $kinds[$step->key] }}</span>
    <b class="k-vial__sum k-num">{{ CostFormat::amount($step->estimated) }}</b>
    @if ($step->missing > 0)<span class="k-vial__unknown"><i aria-hidden="true"></i>{{ translate('missing') }}: {{ $step->missing }}</span>@endif
</button>
