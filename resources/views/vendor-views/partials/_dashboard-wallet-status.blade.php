<x-k.ledger :title="translate('vendor_Wallet')"
            :leadLabel="translate('withdrawable_balance')"
            :leadAmount="$walletMoney->written(amount: $dashboardData['totalEarning'])"
            :rows="[
                ['label' => translate('pending_Withdraw'), 'amount' => $walletMoney->written(amount: $dashboardData['pendingWithdraw'])],
                ['label' => translate('already_Withdrawn'), 'amount' => $walletMoney->written(amount: $dashboardData['withdrawn'])],
                ['label' => translate('total_Commission'), 'amount' => $walletMoney->written(amount: $dashboardData['adminCommission'])],
                ['label' => translate('total_delivery_charge_earned'), 'amount' => $walletMoney->written(amount: $dashboardData['deliveryManChargeEarned'])],
                ['label' => translate('total_tax'), 'amount' => $walletMoney->written(amount: $dashboardData['collectedTotalTax'])],
                ['label' => translate('collected_cash'), 'amount' => $walletMoney->written(amount: $dashboardData['collectedCash'])],
            ]">
    <x-slot:action>
        <a href="javascript:" class="k-ledger__button" role="button" data-toggle="modal" data-target="#balance-modal">{{ translate('withdraw') }}</a>
    </x-slot:action>
</x-k.ledger>
