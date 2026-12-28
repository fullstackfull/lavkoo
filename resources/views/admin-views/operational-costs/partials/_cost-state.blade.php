{{-- Where a cost stands, told by its fill and its word: hatched while it is an estimate, solid once it is settled, an empty ring while nobody knows it. Expects $state (App\Enums\OperationalCosts\CostState). --}}
<span class="k-cost-state is-{{ $state->value }}"><i aria-hidden="true"></i>{{ translate($state->labelKey()) }}</span>
