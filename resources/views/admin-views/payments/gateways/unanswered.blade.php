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

        @forelse ($attempts as $attempt)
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
                    [translate('what_the_gateway_said'), translate($attempt->state === PaymentState::IN_REVIEW ? 'an_answer_a_person_has_to_read' : 'nothing_yet')],
                    [translate('order'), $attempt->order_id ?? translate('no_order_was_written_yet')],
                    [translate('number_at_the_gateway'), $attempt->provider_reference ?? translate('none')],
                    [translate('number_of_this_payment'), $attempt->payment_request_id],
                ]" />
                @if ($waits !== null)
                    <p class="k-pay-note"><x-k.icon name="clock" :size="17" /><span>{{ WordsOfPaying::named($waits) }}</span></p>
                @elseif ($payments->mayEnd(attempt: $attempt))
                    <details class="k-account__keys">
                        <summary>{{ translate('end_this_payment') }}</summary>
                        <form action="{{ route('admin.payments.gateways.unanswered.end', ['attempt' => $attempt->id]) }}" method="post" autocomplete="off">
                            @csrf
                            <p class="k-pay-quiet">{{ translate('look_for_this_payment_in_the_page_of_the_gateway_first_if_its_money_comes_later_it_is_recorded_and_no_order_is_written') }}</p>
                            <x-k.field :label="translate('write_what_you_saw_at_the_gateway')" :for="'because-' . $attempt->id" required><input class="form-control" id="because-{{ $attempt->id }}" name="because" maxlength="500" required></x-k.field>
                            <x-k.step-up id="end-{{ $attempt->id }}" class="k-pay-sure" />
                            <x-k.button type="submit" variant="danger">{{ translate('end_this_payment') }}</x-k.button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <x-k.empty scene="rings_apart" :title="translate('every_payment_has_an_answer')" :text="translate('a_payment_a_gateway_does_not_answer_is_shown_here')" />
        @endforelse
        <div class="k-pager">{!! $attempts->links() !!}</div>
    </div>
@endsection
