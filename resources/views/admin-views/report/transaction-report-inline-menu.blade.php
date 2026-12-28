<x-k.way>
    <x-k.way-to :href="route('admin.transaction.order-transaction-list')" :open="Request::is('admin/transaction/order-transaction-list')">{{translate('order_Transactions')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.transaction.expense-transaction-list')" :open="Request::is('admin/transaction/expense-transaction-list')">{{translate('expense_Transactions')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.report.transaction.refund-transaction-list')" :open="Request::is('admin/report/transaction/refund-transaction-list')">{{translate('refund_Transactions')}}</x-k.way-to>
    @if (Route::has('admin.transaction.wallet-bonus'))
        <x-k.way-to :href="route('admin.transaction.wallet-bonus')" :open="Request::is('admin/transaction/wallet-bonus')">{{ translate('wallet_bonus') }}</x-k.way-to>
    @endif
</x-k.way>
