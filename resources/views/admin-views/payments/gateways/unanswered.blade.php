{{-- Payments a gateway gave no clear answer to. Each holds back another payment for the same basket until somebody knows. --}}
@extends('layouts.admin.app')

@section('title', translate('payments_without_an_answer'))

@php
    use App\Enums\Payments\PaymentState;
    use App\Services\Payments\NameOfAGateway;
    use App\Services\Payments\Panel\WordsOfPaying;
    use App\Services\Storefront\StorefrontChoice;
@endphp

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('payments_without_an_answer')" :subtitle="translate('the_same_basket_cannot_be_paid_again_until_the_gateway_answers_or_you_end_the_payment')" />
        @include('admin-views.payments.gateways._head', ['current' => 'unanswered'])

        <x-k.tabs :items="[
            ['label' => translate('no_answer_from_the_gateway'), 'href' => route('admin.payments.gateways.unanswered'), 'active' => !$isHeld],
            ['label' => translate('numbers_customers_have_not_paid'), 'href' => route('admin.payments.gateways.unanswered', ['held' => 1]), 'active' => $isHeld],
        ]" />

        @forelse ($attempts as $attempt)
            @php($isOpenThere = session('still_open') === $attempt->id || $payments->canNobodyEnd(attempt: $attempt))
            @php($waits = $payments->whyNot(attempt: $attempt))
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
                    [translate('what_the_gateway_said'), translate(match ($attempt->state) { PaymentState::IN_REVIEW => 'an_answer_a_person_has_to_read', PaymentState::WAITING => 'it_waits_for_the_customer', default => 'nothing_yet' })],
                    [translate('can_be_paid_until'), $attempt->shown_until === null ? null : dateForItsReaders($attempt->shown_until, 'j M, H:i')],
                    [translate('order'), $attempt->order_id ?? translate('no_order_was_written_yet')],
                    [translate('number_at_the_gateway'), $attempt->provider_reference ?? translate('none')],
                    [translate('number_of_this_payment'), $attempt->payment_request_id],
                ]" />
                @if ($waits !== null)
                    <p class="k-pay-note"><x-k.icon name="clock" :size="17" /><span>{{ WordsOfPaying::named($waits) }}</span></p>
                @elseif ($payments->mayEnd(attempt: $attempt))
                    <details class="k-account__keys" @if (session('still_open') === $attempt->id) open @endif>
                        <summary>{{ translate('end_this_payment') }}</summary>
                        <form action="{{ route('admin.payments.gateways.unanswered.end', ['attempt' => $attempt->id]) }}" method="post" autocomplete="off">
                            @csrf
                            @if ($isOpenThere)
                                <input type="hidden" name="knowing_it_is_open" value="1">
                                <div class="k-pay-warn" role="alert"><x-k.icon name="alert" :size="20" /><div><p>{{ WordsOfPaying::named($payments->canNobodyEnd(attempt: $attempt) ? 'nobody_can_take_this_number_back_so_the_customer_may_pay_twice' : $payments::STILL_OPEN) }}</p></div></div>
                            @endif
                            <p class="k-pay-quiet">{{ translate('look_for_this_payment_in_the_page_of_the_gateway_first_if_its_money_comes_later_it_is_recorded_and_no_order_is_written') }}</p>
                            <x-k.field :label="translate('write_what_you_saw_at_the_gateway')" :for="'because-' . $attempt->id" required><input class="form-control" id="because-{{ $attempt->id }}" name="because" maxlength="500" required value="{{ session('still_open') === $attempt->id ? old('because') : '' }}"></x-k.field>
                            <x-k.step-up id="end-{{ $attempt->id }}" class="k-pay-sure" />
                            <x-k.button type="submit" variant="danger">{{ translate($isOpenThere ? 'let_the_customer_pay_another_way' : 'end_this_payment') }}</x-k.button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <x-k.empty scene="rings_apart" :title="translate($isHeld ? 'no_customer_holds_an_unpaid_number' : 'every_payment_has_an_answer')" :text="translate($isHeld ? 'a_code_or_request_a_customer_can_still_pay_is_shown_here' : 'a_payment_a_gateway_does_not_answer_is_shown_here')" />
        @endforelse
        <div class="k-pager">{!! $attempts->links() !!}</div>
    </div>
@endsection
