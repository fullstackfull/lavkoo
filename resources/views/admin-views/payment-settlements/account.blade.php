@php
    use App\Services\Payments\Settlements\Enums\LineKind;
@endphp
@extends('layouts.admin.app')

@section('title', $account->label)

@section('content')
    <x-k.area name="payment-settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="$account->label" :subtitle="Str::headline($account->gateway)" :back="route('admin.payment-settlements.accounts.index')" :back-label="translate('accounts_and_their_rules')">
            <x-slot:actions><x-k.button variant="primary" icon="plus" :href="route('admin.payment-settlements.profiles.create', $account->id)">{{ translate('write_new_rules') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        @if ($sight->isEverywhere())
            <form class="k-settle__filters" method="GET">
                <x-k.field :label="translate('from')" for="k-account-from"><input class="form-control" type="date" id="k-account-from" name="from" value="{{ $from }}"></x-k.field>
                <x-k.field :label="translate('to')" for="k-account-until"><input class="form-control" type="date" id="k-account-until" name="until" value="{{ $until }}"></x-k.field>
                <div class="k-settle__ask"><button class="k-btn k-btn--primary" type="submit">{{ translate('apply') }}</button></div>
            </form>
            @forelse ($figures->flatMap(static fn (array $of) => array_values($of)) as $sum)
                <section class="k-settle__balance" aria-label="{{ $sum->currency }}">
                    <h2 class="k-title">{{ translate('what_the_statements_come_to') }} · <span dir="ltr">{{ $sum->currency }}</span></h2>
                    <dl>
                        <div class="is-sum"><dt>{{ translate('opening_balance') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->opening->toFloat(), $sum->currency) }}</dd></div>
                        @foreach (LineKind::cases() as $kind)
                            @continue($kind->isHeldMoney() || !isset($sum->byKind[$kind->value]))
                            <div><dt>{{ $kind->inWords() }}@if (!$kind->isOwed()) <small>{{ translate('not_counted') }}</small>@endif</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->byKind[$kind->value]->toFloat(), $sum->currency) }}</dd></div>
                        @endforeach
                        @foreach ([LineKind::Held, LineKind::Released] as $kind)
                            @isset($sum->byKind[$kind->value])<div class="is-held"><dt>{{ $kind->inWords() }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->byKind[$kind->value]->toFloat(), $sum->currency) }}</dd></div>@endisset
                        @endforeach
                        <div class="is-sum"><dt>{{ translate('the_provider_owes') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->payable()->toFloat(), $sum->currency) }}</dd></div>
                        <div><dt>{{ translate('the_provider_transferred') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->announced->toFloat(), $sum->currency) }}</dd></div>
                        <div><dt>{{ translate('the_bank_received') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->received->toFloat(), $sum->currency) }}</dd></div>
                        <div class="is-sum"><dt>{{ translate('closing_balance') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->closing()->toFloat(), $sum->currency) }}</dd></div>
                        <div @class(['is-sum', 'is-apart' => !$sum->open()->isZero()])><dt>{{ translate('owed_and_not_in_the_bank') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->open()->toFloat(), $sum->currency) }}</dd></div>
                        <div class="is-held"><dt>{{ translate('held_by_the_provider') }} <small>{{ translate('still_the_shops_money_and_no_fee') }}</small></dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum->held()->toFloat(), $sum->currency) }}</dd></div>
                    </dl>
                </section>
            @empty
                <x-k.empty scene="rings" :title="translate('no_statement_was_read_for_this_account_yet')" />
            @endforelse
        @endif

        <h2 class="k-title">{{ translate('rules_of_this_account') }}</h2>
        @if ($profiles->isEmpty())
            <p class="k-muted">{{ translate('no_rules_hold_yet') }}</p>
        @else
            <ul class="k-settle__accounts">
                @foreach ($profiles as $profile)
                    <li>
                        <a href="{{ route('admin.payment-settlements.profiles.edit', $profile->id) }}">
                            <b><bdi>{{ $profile->name }}</bdi></b>
                            <span>{{ collect([$profile->market === null ? null : \App\Services\Storefront\StorefrontChoice::nameOf(country: $profile->market), $profile->currency])->filter()->implode(' · ') ?: translate('holds_for_everything_without_rules_of_its_own') }}</span>
                            <span>{{ translate('from') }} {{ dateForItsReaders($profile->starts_on, 'j M Y') }}@if ($profile->ends_on) {{ translate('to') }} {{ dateForItsReaders($profile->ends_on, 'j M Y') }}@endif</span>
                            <x-k.badge :tone="['approved' => 'success', 'proposed' => 'info'][$profile->state->value] ?? 'neutral'">{{ $profile->state->inWords() }}</x-k.badge>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
