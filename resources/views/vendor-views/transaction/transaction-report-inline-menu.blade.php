<x-k.way>
    <x-k.way-to :href="route('vendor.transaction.order-list')" :open="Request::is('vendor/transaction/order-list')">{{ translate('order_Transactions') }}</x-k.way-to>
    <x-k.way-to :href="route('vendor.transaction.expense-list')" :open="Request::is('vendor/transaction/expense-list')">{{ translate('expense_Transactions') }}</x-k.way-to>
</x-k.way>
