@foreach ($data['platformWallets'] as $wallet)
    <x-k.ledger :title="translate('Admin_Wallet') . (count($data['platformWallets']) > 1 && $wallet['money']->currencyCode() !== null ? ' (' . $wallet['money']->currencyCode() . ')' : '')"
                :leadLabel="translate('in-house_earning')"
                :leadAmount="$wallet['money']->written(amount: $wallet['figures']['inhouse_earning'])"
                :rows="array_map(static fn (string $figure): array => ['label' => translate($figure), 'amount' => $wallet['money']->written(amount: $wallet['figures'][$figure])],
                    ['commission_earned', 'delivery_charge_earned', 'total_tax_collected', 'pending_amount'])" />
@endforeach
