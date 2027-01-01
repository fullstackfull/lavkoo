<x-k.tabs :items="[
    ['label' => translate('payments_of_the_gateways'), 'href' => route('admin.payment-settlements.index'), 'active' => $at === 'payments'],
    ['label' => translate('what_does_not_agree'), 'href' => route('admin.payment-settlements.differences.index'), 'active' => $at === 'differences', 'count' => $open ?? null],
    ['label' => translate('accounts_and_their_rules'), 'href' => route('admin.payment-settlements.accounts.index'), 'active' => $at === 'accounts'],
]" />
