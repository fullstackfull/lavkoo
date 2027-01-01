{{-- What one market shows of paying later: which companies, in which order, what waits in the draft and the versions before. --}}
@extends('layouts.admin.app')

@section('title', translate('pay_plan_plans_under_the_price'))

@use('App\Services\Payments\PayPlans\Desk\WordsOfThePlans')

@section('content')
    <x-k.area name="payments" script />
    <x-k.area name="pay-plans" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('pay_plan_plans_under_the_price')" :subtitle="translate('pay_plan_what_a_customer_may_pay_later_stands_under_the_price_and_starts_no_request')" />
        @include('admin-views.payments.plans._head', ['current' => 'index', 'here' => static fn (string $key): string => route('admin.payments.plans.index', ['market' => $key])])

        @foreach ($conflicts as $conflict)
            @php($said = $words->of(change: $conflict))
            <p class="k-pay-note is-bad"><x-k.icon name="alert" :size="17" /><span><bdi>{{ $said['what'] }}</bdi>@if ($said['field']): {{ $said['field'] }}@endif — {{ translate('both_of_you_changed_this_and_theirs_stayed') }}</span></p>
        @endforeach
        @if ($draft->isBegun) @include('admin-views.payments.plans._draft') @endif

        @if ($companies === [])
            <x-k.empty scene="rings_apart" :title="translate('pay_plan_no_company_of_this_shop_lets_pay_later')"><x-slot:action><x-k.button :href="route('admin.payments.gateways.index')">{{ translate('payment_gateways') }}</x-k.button></x-slot:action></x-k.empty>
        @else
            <form action="{{ route('admin.payments.plans.order') }}" method="post" class="k-pane k-sheet" data-k-save-bar>
                @csrf
                <input type="hidden" name="market" value="{{ $market->key }}">
                <x-k.part :title="translate('pay_plan_order_of_the_companies')" :lead="translate('drag_a_way_or_write_its_number_the_smaller_comes_first')">
                    <ol class="k-line-up" data-k-line-up>
                        @foreach ($companies as $key => $company)
                            @php($name = $company->name())
                            @php($isPaying = in_array($key, $paying, true))
                            <li @class(['is-hidden' => !$isPaying])>
                                <span class="k-line-up__grip" data-k-grip aria-hidden="true"><i></i></span>
                                <label class="k-line-up__place"><span class="visually-hidden">{{ translate('place') }}: {{ $name }}</span><input class="form-control k-num" type="number" min="1" max="99" name="places[{{ $key }}]" value="{{ $loop->iteration }}" data-k-place @disabled(!$mayWrite)></label>
                                @include('admin-views.payments.plans._mark', ['logo' => $marks[$key] ?? null])
                                <div class="k-line-up__who">
                                    <b><bdi>{{ $name }}</bdi></b>
                                    @if ($company->isABank())<small>{{ translate('pay_plan_a_bank_and_no_company_that_lends_it_stands_after_them') }}</small>@endif
                                    <small @class(['is-bad' => !$isPaying])>{{ translate($isPaying ? 'pay_plan_takes_payments_here' : 'pay_plan_takes_no_payments_here_so_nothing_is_shown') }}</small>
                                    <small>{{ $draft->content->isDecided(gateway: $key)
                                        ? sideBySide([WordsOfThePlans::field('product') . ': ' . translate($draft->content->shows(gateway: $key, place: 'product') ? 'shown' : 'hidden'), WordsOfThePlans::field('cart') . ': ' . translate($draft->content->shows(gateway: $key, place: 'cart') ? 'shown' : 'hidden')])
                                        : translate('pay_plan_nobody_decided') }}</small>
                                </div>
                                <x-k.button size="sm" :href="route('admin.payments.gateways.plans.show', ['gateway' => $key, 'market' => $market->key])">{{ translate('pay_plan_set_it_up') }}</x-k.button>
                            </li>
                        @endforeach
                    </ol>
                </x-k.part>
                @include('admin-views.payments.plans._keep')
            </form>
        @endif

        @if ($versions->isNotEmpty())
            <section class="k-pane k-pay-pad">
                <h2 class="k-title">{{ translate('versions') }}</h2>
                @include('admin-views.payments.plans._versions', ['openNumber' => null])
            </section>
        @endif
    </div>
@endsection
