@php
    use App\Services\Payments\Settlements\Enums\ItemKind;

    $settled = $item->settled_currency ?? $item->paid_currency;
    $written = static fn (mixed $amount, ?string $currency): ?string => $amount === null ? null : amountWithCode(is_object($amount) ? $amount->toFloat() : $amount, $currency);
    $ties = $item->ties->sortBy('id');
    $unsure = $item->worked_out_by['unsure'] ?? [];
@endphp
@extends('layouts.admin.app')

@section('title', $item->kind->inWords())

@section('content')
    <x-k.area name="payment-settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="$item->order_id ? translate('order') . ' ' . $item->order_id : $item->kind->inWords()" :subtitle="sideBySide([$item->kind->inWords(), dateForItsReaders($item->happened_on, 'j M Y')])" :back="route('admin.payment-settlements.index')" :back-label="translate('settlements_of_the_gateways')" />
        @if ($item->environment !== 'live')<p class="k-settle__test"><x-k.icon name="alert" :size="18" />{{ translate('these_payments_are_of_a_test_and_no_money_moved') }}</p>@endif

        @include('admin-views.payment-settlements.partials._facts')

        <div class="k-settle__road">
            <section>
                <h2>{{ translate('the_order') }}</h2>
                <dl class="k-facts k-facts--lines">
                    @if ($item->order_id)<div><dt>{{ translate('order') }}</dt><dd><a class="k-num" href="{{ route('admin.orders.details', ['id' => $item->order_id]) }}">{{ $item->order_id }}</a></dd></div>@endif
                    @if ($item->order_amount !== null)<div><dt>{{ translate('amount_of_the_order') }}</dt><dd class="k-num" dir="ltr">{{ $written($item->order_amount, $item->order_currency) }}</dd></div>@endif
                    <div><dt>{{ translate('market') }}</dt><dd>{{ $market }}</dd></div>
                    @if ($company)<div><dt>{{ translate('company') }}</dt><dd><bdi>{{ $company }}</bdi></dd></div>@endif
                </dl>
            </section>
            <section>
                <h2>{{ translate('the_payment') }}</h2>
                <dl class="k-facts k-facts--lines">
                    <div><dt>{{ translate('the_customer_paid') }}</dt><dd class="k-num" dir="ltr">{{ $written($item->paid_amount, $item->paid_currency) }}</dd></div>
                    <div><dt>{{ translate('merchant_account') }}</dt><dd><a href="{{ route('admin.payment-settlements.accounts.show', $item->merchant_account_id) }}"><bdi>{{ $item->account?->label }}</bdi></a></dd></div>
                    @if ($item->way)<div><dt>{{ translate('way_of_paying') }}</dt><dd>{{ sideBySide([translate('way_of_paying_' . $item->way), $item->programme ? Str::headline($item->programme) : null]) }}</dd></div>@endif
                    <div><dt>{{ translate('number_of_the_provider') }}</dt><dd><bdi class="k-num" dir="ltr">{{ $item->provider_reference ?? '—' }}</bdi></dd></div>
                    <div><dt>{{ translate('number_of_the_attempt') }}</dt><dd><bdi class="k-num" dir="ltr">{{ $item->attempt_key }}</bdi></dd></div>
                    @if ($item->parent)<div><dt>{{ translate('the_payment_it_belongs_to') }}</dt><dd><a href="{{ route('admin.payment-settlements.show', $item->parent_id) }}" dir="ltr">{{ $written($item->parent->paid_amount, $item->parent->paid_currency) }}</a></dd></div>@endif
                    @foreach ($item->children as $child)<div><dt>{{ $child->kind->inWords() }}</dt><dd><a href="{{ route('admin.payment-settlements.show', $child->id) }}" dir="ltr">{{ $written($child->paid_amount, $child->paid_currency) }}</a></dd></div>@endforeach
                </dl>
            </section>
            <section>
                <h2>{{ translate('what_was_expected') }}</h2>
                @if ($item->profile)
                    <dl class="k-facts k-facts--lines">
                        <div><dt>{{ translate('before_the_fees') }}</dt><dd class="k-num" dir="ltr">{{ $written($item->settled_amount, $settled) ?? '—' }}</dd></div>
                        <div><dt>{{ translate('fee_of_the_provider') }}</dt><dd class="k-num" dir="ltr">{{ $written($item->expected_fee, $settled) ?? translate('nobody_said') }}</dd></div>
                        @if ($item->expected_share !== null)<div><dt>{{ translate('of_it_for_the_instalments') }}</dt><dd class="k-num" dir="ltr">{{ $written($item->expected_share, $settled) }}</dd></div>@endif
                        <div><dt>{{ translate('tax_on_the_fee') }}</dt><dd class="k-num" dir="ltr">{{ $written($item->expected_fee_tax, $settled) ?? translate('nobody_said') }}</dd></div>
                        <div class="is-sum"><dt>{{ translate('should_reach_the_bank') }}</dt><dd class="k-num" dir="ltr">{{ $written($item->expected_net, $settled) ?? '—' }}</dd></div>
                        @if ($item->expected_on)<div><dt>{{ translate('due_on') }}</dt><dd>{{ dateForItsReaders($item->expected_on, 'j M Y') }}</dd></div>@endif
                        @if ($item->rate !== null && $item->paid_currency !== $settled)<div><dt>{{ translate('rate_of_exchange') }}</dt><dd><span class="k-num" dir="ltr">{{ rtrim(rtrim($item->rate, '0'), '.') }}</span> <small>{{ sideBySide([translate($item->rate_from), dateForItsReaders($item->rate_day, 'j M Y')]) }}</small></dd></div>@endif
                        @if ($item->books_amount !== null)<div><dt>{{ translate('in_the_books') }}</dt><dd class="k-num" dir="ltr">{{ $written($item->books_amount, $item->books_currency) }}</dd></div>@endif
                        <div><dt>{{ translate('the_rules_it_was_taken_under') }}</dt><dd><a href="{{ route('admin.payment-settlements.profiles.edit', $item->profile_id) }}"><bdi>{{ $item->profile->name }}</bdi></a></dd></div>
                    </dl>
                    @if ($unsure !== [])<p class="k-note">{{ translate('another_charge_holds_for_some_cards_or_ways_and_the_provider_did_not_say_which_this_was') }}</p>@endif
                @else
                    <p class="k-muted">{{ translate('no_rules_held_for_this_payment_so_nothing_is_expected_of_it_yet') }}</p>
                @endif
            </section>
            <section>
                <h2>{{ translate('the_statement') }}</h2>
                @forelse ($ties->groupBy('statement_key') as $statement => $lines)
                    <p class="k-note"><bdi class="k-num" dir="ltr">{{ $statement }}</bdi></p>
                    <dl class="k-facts k-facts--lines">
                        @foreach ($lines as $tie)
                            <div @class(['is-off' => $tie->in_force === null || $tie->repeats !== null])><dt>{{ sideBySide([$tie->kind->inWords(), $tie->in_force === null ? translate('statement_taken_back') : ($tie->repeats === null ? null : translate('told_a_second_time'))]) }}</dt><dd class="k-num" dir="ltr">{{ $written($tie->amount, $tie->currency) }}</dd></div>
                        @endforeach
                    </dl>
                @empty
                    <p class="k-muted">{{ translate('no_statement_speaks_of_it_yet') }}</p>
                @endforelse
                @if ($standing->real !== null)
                    <dl class="k-facts k-facts--lines"><div class="is-sum"><dt>{{ translate('left_for_the_shop') }}</dt><dd class="k-num" dir="ltr">{{ $written($standing->real, $settled) }}</dd></div></dl>
                @endif
            </section>
            <section>
                <h2>{{ translate('the_transfer_and_the_bank') }}</h2>
                @forelse ($item->shares as $share)
                    <dl class="k-facts k-facts--lines">
                        <div><dt>{{ translate('transfer_to_the_bank') }}</dt><dd><a href="{{ route('admin.payment-settlements.index', ['search' => $share->reference]) }}"><bdi class="k-num" dir="ltr">{{ $share->reference }}</bdi></a></dd></div>
                        <div><dt>{{ translate('the_share_of_this_payment') }}</dt><dd class="k-num" dir="ltr">{{ $written($share->amount, $share->currency) }}</dd></div>
                        <div><dt>{{ translate('the_bank_received') }}</dt><dd>@if ($share->arrived !== null)<span class="k-num" dir="ltr">{{ $written($share->arrived, $share->currency) }}</span> <small>{{ dateForItsReaders($share->arrived_on, 'j M Y') }}</small>@elseif ($share->arrived_on){{ translate('the_transfer_came_short_and_nobody_can_say_of_which_payment') }}@else{{ translate('fact_not_yet') }}@endif</dd></div>
                        @if ($share->bank_reference)<div><dt>{{ translate('line_of_the_bank') }}</dt><dd><a href="{{ route('admin.payment-settlements.index', ['search' => $share->bank_reference]) }}"><bdi class="k-num" dir="ltr">{{ $share->bank_reference }}</bdi></a></dd></div>@endif
                    </dl>
                @empty
                    <p class="k-muted">{{ translate('no_transfer_was_announced_for_it_yet') }}</p>
                @endforelse
            </section>
            <section>
                <h2>{{ translate('what_odoo_has_of_it') }}</h2>
                <p>{{ $standing->isInOdoo->inWords() }} @if ($standing->odooReference)<bdi class="k-num" dir="ltr">{{ $standing->odooReference }}</bdi>@endif</p>
            </section>
        </div>

        @if ($differences->isNotEmpty() || $about->isNotEmpty())
            <h2 class="k-title">{{ translate('what_does_not_agree') }}</h2>
            <ul class="k-settle__differences">
                @foreach ($about as $row)@include('admin-views.payment-settlements.partials._difference', ['hasItem' => false, 'mayDecide' => false])@endforeach
                @foreach ($differences as $row)@include('admin-views.payment-settlements.partials._difference', ['hasItem' => false])@endforeach
            </ul>
        @endif

        @if ($mayDecide && $item->kind === ItemKind::Collected)
            <details class="k-settle__explain">
                <summary>{{ translate('the_gateway_cannot_give_this_money_back') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                <p class="k-note">{{ translate('write_down_what_the_customer_is_owed_it_stays_open_until_two_people_agree_and_no_money_moves_from_here') }}</p>
                <form class="k-fields" method="POST" action="{{ route('admin.payment-settlements.claim', $item->id) }}">
                    @csrf
                    <x-k.field :label="translate('amount') . ' (' . $item->paid_currency . ')'" for="k-claim-amount" :error="$errors->first('amount')" required><input class="form-control" type="number" step="any" min="0" dir="ltr" id="k-claim-amount" name="amount" value="{{ old('amount') }}" required></x-k.field>
                    <x-k.field :label="translate('note')" for="k-claim-note" :error="$errors->first('note')" required><input class="form-control" type="text" id="k-claim-note" name="note" maxlength="500" value="{{ old('note') }}" required></x-k.field>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('write_the_claim_down') }}</button>
                </form>
            </details>
        @endif
    </div>
@endsection
