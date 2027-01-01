{{-- The way from a gateway to what it shows under a price. It stands only where the gateway can show a plan and its tables are there. --}}
@if (app(\App\Services\Payments\PayPlans\Desk\PlanDesk::class)->isReady() && app(\App\Services\Payments\PayPlans\Desk\WhoPaysLater::class)->find(gateway: $gateway->key) !== null)
    <a href="{{ route('admin.payments.gateways.plans.show', ['gateway' => $gateway->key]) }}">{{ translate('pay_plan_plan_under_the_price') }}</a>
@endif
