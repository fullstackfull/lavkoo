<x-k.ledger :title="translate('Admin_Wallet')"
            :leadLabel="translate('in-house_earning')"
            :leadAmount="$data['walletMoney']->written(amount: $data['inhouse_earning'])"
            :rows="[
                ['label' => translate('commission_earned'), 'amount' => $data['walletMoney']->written(amount: $data['commission_earned'])],
                ['label' => translate('delivery_charge_earned'), 'amount' => $data['walletMoney']->written(amount: $data['delivery_charge_earned'])],
                ['label' => translate('total_tax_collected'), 'amount' => $data['walletMoney']->written(amount: $data['total_tax_collected'])],
                ['label' => translate('pending_amount'), 'amount' => $data['walletMoney']->written(amount: $data['pending_amount'])],
            ]" />
