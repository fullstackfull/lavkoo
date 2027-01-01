{{-- Money a gateway told of that did not fit its payment. One person writes what the gateway's page shows, another agrees. --}}
@extends('layouts.admin.app')

@section('title', translate('money_put_aside'))

@php
    use App\Services\Payments\NameOfAGateway;
    use App\Services\Payments\Panel\WordsOfPaying;
    use App\Services\Storefront\StorefrontChoice;
@endphp

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('money_put_aside')" :subtitle="translate('look_at_the_page_of_the_gateway_write_what_it_shows_and_another_person_approves_it')" />
        @include('admin-views.payments.gateways._head', ['current' => 'put-aside'])

        @forelse ($attempts as $attempt)
            @php($decision = $waiting[$attempt->id] ?? null)
            <article class="k-pane k-account k-unanswered">
                <header class="k-account__head">
                    <x-k.flag :market="$attempt->market" :size="34" />
                    <div>
                        <h2><bdi>{{ NameOfAGateway::shown(key: $attempt->gateway) }}</bdi></h2>
                        <p>{{ sideBySide([StorefrontChoice::nameOf(country: $attempt->market), $attempt->sent_at === null ? null : dateForItsReaders($attempt->sent_at, 'j M, H:i')]) }}</p>
                    </div>
                    <b class="k-num k-unanswered__sum">{{ amountWithCode(amount: $attempt->amount, currencyCode: $attempt->currency) }}</b>
                </header>
                <x-k.facts :items="[
                    [translate('why_it_waits'), WordsOfPaying::putAside($attempt->raised?->value)],
                    [translate('order'), $attempt->order_id ?? translate('no_order_was_written_yet')],
                    [translate('number_at_the_gateway'), $attempt->provider_reference ?? translate('none')],
                    [translate('number_of_this_payment'), $attempt->payment_request_id],
                ]" />
                @if ($decision !== null)
                    <x-k.facts :items="array_values(array_filter([
                        [translate('what_was_written'), $decision->is_its_money ? translate('it_is_the_money_of_this_order') : translate('it_is_not_the_money_of_this_order')],
                        $decision->is_its_money ? [translate('number_at_the_gateway'), $decision->reference] : null,
                        $decision->is_its_money ? [translate('amount'), amountWithCode(amount: $decision->amount, currencyCode: $decision->currency)] : null,
                        [translate('what_shows_it'), $decision->evidence],
                    ]))" />
                    @if (!$money->mayDecide(attempt: $attempt))
                        <p class="k-pay-note"><x-k.icon name="clock" :size="17" /><span>{{ translate('it_waits_for_another_person') }}</span></p>
                    @else
                        @if ($money->mayAgree(decision: $decision, attempt: $attempt, adminId: $adminId))
                            <form action="{{ route('admin.payments.gateways.put-aside.agree', ['decision' => $decision->id]) }}" method="post" autocomplete="off">
                                @csrf
                                <x-k.step-up id="agree-{{ $decision->id }}" class="k-pay-sure" />
                                <x-k.button type="submit" variant="primary">{{ translate('i_looked_at_the_gateway_and_agree') }}</x-k.button>
                            </form>
                        @else
                            <p class="k-pay-note"><x-k.icon name="clock" :size="17" /><span>{{ translate('another_person_approves_what_you_wrote') }}</span></p>
                        @endif
                        <form action="{{ route('admin.payments.gateways.put-aside.drop', ['decision' => $decision->id]) }}" method="post">
                            @csrf
                            <x-k.button type="submit" variant="ghost">{{ translate('drop_it') }}</x-k.button>
                        </form>
                    @endif
                @elseif ($money->mayDecide(attempt: $attempt))
                    @foreach ([true, false] as $isItsMoney)
                        @continue($money->whyNot(attempt: $attempt, isItsMoney: $isItsMoney) !== null)
                        @php($id = ($isItsMoney ? 'its-' : 'not-') . $attempt->id)
                        <details class="k-account__keys">
                            <summary>{{ $isItsMoney ? translate('it_is_the_money_of_this_order') : translate('it_is_not_the_money_of_this_order') }}</summary>
                            <form action="{{ route('admin.payments.gateways.put-aside.write', ['attempt' => $attempt->id]) }}" method="post" autocomplete="off">
                                @csrf
                                <input type="hidden" name="is_its_money" value="{{ (int) $isItsMoney }}">
                                <p class="k-pay-quiet">{{ $isItsMoney ? translate('copy_the_number_the_amount_and_the_currency_from_the_page_of_the_gateway') : translate('the_order_can_then_be_paid_again_and_no_money_is_sent_back') }}</p>
                                @if ($isItsMoney)
                                    <div class="k-pay-fields">
                                        <x-k.field :label="translate('number_at_the_gateway')" :for="'reference-' . $id" required><input class="form-control k-num" id="reference-{{ $id }}" name="reference" maxlength="191" dir="ltr" required></x-k.field>
                                        <x-k.field :label="translate('amount')" :for="'amount-' . $id" required><input class="form-control k-num" id="amount-{{ $id }}" name="amount" maxlength="20" inputmode="decimal" dir="ltr" required></x-k.field>
                                        <x-k.field :label="translate('currency')" :for="'currency-' . $id" required><input class="form-control k-num" id="currency-{{ $id }}" name="currency" minlength="3" maxlength="3" dir="ltr" required></x-k.field>
                                    </div>
                                @endif
                                <x-k.field :label="translate('write_what_you_saw_at_the_gateway')" :for="'evidence-' . $id" required><input class="form-control" id="evidence-{{ $id }}" name="evidence" maxlength="500" required></x-k.field>
                                <x-k.button type="submit" :variant="$isItsMoney ? 'primary' : 'danger'">{{ translate('send_it_for_approval') }}</x-k.button>
                            </form>
                        </details>
                    @endforeach
                @endif
            </article>
        @empty
            <x-k.empty scene="rings_apart" :title="translate('no_money_is_put_aside')" :text="translate('money_that_does_not_fit_its_payment_is_shown_here')" />
        @endforelse
        <div class="k-pager">{!! $attempts->links() !!}</div>
    </div>
@endsection
