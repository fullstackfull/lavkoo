{{-- The three figures of one account, side by side and never taken from each other. Expects $balance and $companies. --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
<x-k.totals :items="[
    ['label' => translate('we_owe_them'), 'value' => CostFormat::amount($balance->owed, $balance->currency), 'note' => $companies[$balance->companyId] ?? null],
    ['label' => translate('they_hold_of_ours'), 'value' => CostFormat::amount($balance->held, $balance->currency)],
    ['label' => translate('we_ask_back'), 'value' => CostFormat::amount($balance->claimed, $balance->currency), 'note' => $balance->claimsWithoutAFigure > 0 ? translate('claims_without_an_amount') . ': ' . $balance->claimsWithoutAFigure : null],
]" />
