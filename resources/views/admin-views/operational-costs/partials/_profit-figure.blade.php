{{-- A profit figure with its margin and how complete it is. Expects $profit (?Money, a dash when absent), $margin (?Money), $completeness (?string, the wording) and $complete (bool);
     optional $gaps (ConversionGaps): what the figure left out for want of an exchange rate. --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
<span class="k-cost-figure"><b class="k-num">{{ CostFormat::amount($profit) }}</b>
    @if ($margin !== null)<span class="k-cost-figure__share k-num">{{ CostFormat::percent($margin) }}</span>@endif
    @if ($completeness !== null)<span @class(['k-cost-figure__state', 'is-open' => ! $complete])>{{ $completeness }}</span>@endif
    @isset($gaps)
        @include('admin-views.operational-costs.partials._conversion-gaps', ['gaps' => $gaps])
    @endisset
</span>
