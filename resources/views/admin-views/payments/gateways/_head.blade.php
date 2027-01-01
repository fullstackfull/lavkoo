{{-- The pages of the gateways, and what is written and not published yet. $current is the page that is open. --}}
@php($current = $current ?? null)
<x-k.way>
    <x-k.way-to :href="route('admin.payments.gateways.index')" :open="$current === 'index'">{{ translate('payment_gateways') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.payments.gateways.places')" :open="$current === 'places'">{{ translate('order_of_the_ways_to_pay') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.payments.gateways.preview')" :open="$current === 'preview'">{{ translate('preview_of_paying') }}</x-k.way-to>
    @if (Route::has('admin.payments.plans.index'))
        <x-k.way-to :href="route('admin.payments.plans.index')">{{ translate('pay_plan_plans_under_the_price') }}</x-k.way-to>
    @endif
    @unless ($isOneMarket)
        <x-k.way-to :href="route('admin.payments.gateways.copying')" :open="$current === 'copy'">{{ translate('copy_to_another_market') }}</x-k.way-to>
    @endunless
    @if (\App\Services\Payments\Panel\PaymentPanelPermissionService::can(permission: \App\Services\Payments\Panel\PaymentPanelPermissionService::END_ATTEMPTS))
        <x-k.way-to :href="route('admin.payments.gateways.unanswered')" :open="$current === 'unanswered'">{{ translate('payments_without_an_answer') }}</x-k.way-to>
        <x-k.way-to :href="route('admin.payments.gateways.put-aside')" :open="$current === 'put-aside'">{{ translate('money_put_aside') }}</x-k.way-to>
    @endif
    @if (\App\Services\Payments\Panel\PaymentPanelPermissionService::can(permission: \App\Services\Payments\Panel\PaymentPanelPermissionService::REFUND))
        <x-k.way-to :href="route('admin.payments.gateways.refunds')" :open="$current === 'refunds'">{{ translate('refunds_to_finish_by_hand') }}</x-k.way-to>
    @endif
    <x-k.way-to :href="route('admin.payments.gateways.history')" :open="$current === 'history'">{{ translate('versions') }}</x-k.way-to>
</x-k.way>
@if ($draft->isBegun && $current !== 'draft')
    <aside @class(['k-undecided', 'is-overtaken' => $draft->isOvertaken()])>
        <b class="k-num">{{ count($draft->changes) }}</b>
        <p>
            <strong>{{ translate('changes_in_your_draft_are_not_in_force') }}</strong>
            @if ($draft->isOvertaken())<span>{{ translate('somebody_else_published_since_you_began') }}</span>@endif
        </p>
        <x-k.button variant="primary" size="sm" :href="route('admin.payments.gateways.draft')">{{ translate('see_the_difference_and_publish') }}</x-k.button>
    </aside>
@endif
@if ($errors->any())
    <div class="k-pay-warn" role="alert"><x-k.icon name="alert" :size="20" /><div>@foreach (array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach</div></div>
@endif
