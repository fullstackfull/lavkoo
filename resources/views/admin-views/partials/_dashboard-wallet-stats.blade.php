@foreach ($data['platformWallets'] as $wallet)
    <x-k.ledger :title="translate('Admin_Wallet') . (count($data['platformWallets']) > 1 && $wallet['money']->currencyCode() !== null ? ' (' . $wallet['money']->currencyCode() . ')' : '')"
                :leadLabel="translate('in-house_earning')"
                :leadAmount="$wallet['money']->written(amount: $wallet['figures']['inhouse_earning'])"
                :rows="[
                    ['label' => translate('commission_earned'), 'amount' => $wallet['money']->written(amount: $wallet['figures']['commission_earned'])],
                    ['label' => translate('delivery_charge_earned'), 'amount' => $wallet['money']->written(amount: $wallet['figures']['delivery_charge_earned'])],
                    ['label' => translate('total_tax_collected'), 'amount' => $wallet['money']->written(amount: $wallet['figures']['total_tax_collected'])],
                    ['label' => translate('pending_amount'), 'amount' => $wallet['money']->written(amount: $wallet['figures']['pending_amount'])],
                ]" />
@endforeach
