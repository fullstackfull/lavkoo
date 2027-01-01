<x-k.way>
    @if (\App\Services\Payments\Panel\PaymentPanelSwitch::isShownInTheMenu())
        <x-k.way-to :href="route('admin.payments.gateways.index')">{{ translate('payment_gateways') }}</x-k.way-to>
    @endif
    <x-k.way-to :href="route('admin.third-party.payment-method.index')" :open="Request::is('admin/third-party/payment-method')">{{ translate('digital_payment') }}</x-k.way-to>
    @if (app(\App\Services\Payments\GatewayAccountRegistry::class)->isEnabled())
        <x-k.way-to :href="route('admin.third-party.payment-method.accounts.index')" :open="Request::is('admin/third-party/payment-method/accounts')">{{ translate('gateway_accounts_of_the_companies') }}</x-k.way-to>
    @endif
    <x-k.way-to :href="route('admin.third-party.offline-payment-method.index')" :open="Request::is('admin/third-party/offline-payment-method/*')">{{ translate('offline_payment') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.third-party.withdraw-method.list')" :open="Request::is('admin/third-party/withdraw-method/*')">{{ translate('withdrawal_Methods') }}</x-k.way-to>
</x-k.way>
