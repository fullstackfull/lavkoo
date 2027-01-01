{{-- The pages of the plans under a price, the market they speak of, and what is written and not published yet. $current is the page that is open; $here is the address of this page in another market. --}}
@php($current = $current ?? null)
<x-k.way>
    <x-k.way-to :href="route('admin.payments.gateways.index')">{{ translate('payment_gateways') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.payments.plans.index', ['market' => $market->key])" :open="$current === 'index'">{{ translate('pay_plan_plans_under_the_price') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.payments.plans.preview', ['market' => $market->key])" :open="$current === 'preview'">{{ translate('pay_plan_preview') }}</x-k.way-to>
</x-k.way>
@unless ($isOneMarket)
    <nav class="k-pay-markets" aria-label="{{ translate('market') }}">
        @foreach ($markets as $one)<a href="{{ $here($one->key) }}" @if ($one->key === $market->key) aria-current="page" @endif><x-k.flag :market="$one->key" :size="28" />{{ $one->name }}</a>@endforeach
    </nav>
@endunless
@if ($draft->isBegun && $current !== 'index')
    <aside @class(['k-undecided', 'is-overtaken' => $draft->isOvertaken()])>
        <b class="k-num">{{ count($draft->changes) }}</b>
        <p>
            <strong>{{ translate('changes_in_your_draft_are_not_in_force') }}</strong>
            @if ($draft->isOvertaken())<span>{{ translate('somebody_else_published_since_you_began') }}</span>@endif
        </p>
        <x-k.button variant="primary" size="sm" :href="route('admin.payments.plans.index', ['market' => $market->key]) . '#draft'">{{ translate('see_the_difference_and_publish') }}</x-k.button>
    </aside>
@endif
@if ($errors->any())
    <div class="k-pay-warn" role="alert"><x-k.icon name="alert" :size="20" /><div>@foreach (array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach</div></div>
@endif
