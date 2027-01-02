@extends('layouts.admin.app')

@section('title', translate('accounts_and_their_rules'))

@section('content')
    <x-k.area name="payment-settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="translate('accounts_and_their_rules')" :subtitle="translate('when_the_money_of_each_account_is_due_and_what_the_provider_keeps')" />
        @include('admin-views.payment-settlements.partials._ways', ['at' => 'accounts'])
        @if ($accounts->isEmpty())
            <x-k.empty scene="rings" :title="translate('no_merchant_account_is_kept_yet')" />
        @else
            <ul class="k-settle__accounts">
                @foreach ($accounts as $account)
                    @php $rules = $profiles->get($account->id, collect())->countBy(static fn ($profile) => $profile->state->value); @endphp
                    <li>
                        <a href="{{ route('admin.payment-settlements.accounts.show', $account->id) }}">
                            <b><bdi>{{ $account->label }}</bdi></b>
                            <span>{{ sideBySide([Str::headline($account->gateway), $account->environment === 'live' ? null : translate('account_of_a_test')]) }}</span>
                            @if ($rules->get('approved'))<x-k.badge tone="success">{{ translate('rules_hold') }}</x-k.badge>@else<x-k.badge tone="warning">{{ translate('no_rules_hold_yet') }}</x-k.badge>@endif
                            @if ($rules->get('proposed'))<x-k.badge tone="info">{{ translate('rules_wait_for_a_second_person') }}</x-k.badge>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
