{{-- Money to give back that no gateway will finish. Nothing is sent from here; a person writes down what was done. --}}
@extends('layouts.admin.app')

@section('title', translate('refunds_to_finish_by_hand'))

@php
    use App\Enums\Payments\RefundState;
    use App\Services\Payments\NameOfAGateway;
    use App\Services\Storefront\StorefrontChoice;
@endphp

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('refunds_to_finish_by_hand')" :subtitle="translate('nothing_is_sent_from_here_give_the_money_back_first_then_write_it_down')" />
        @include('admin-views.payments.gateways._head', ['current' => 'refunds'])

        @forelse ($waiting as $refund)
            <article class="k-pane k-account k-unanswered">
                <header class="k-account__head">
                    <x-k.flag :market="$refund->attempt->market" :size="34" />
                    <div>
                        <h2><bdi>{{ NameOfAGateway::shown(key: $refund->attempt->gateway) }}</bdi></h2>
                        <p>{{ sideBySide([StorefrontChoice::nameOf(country: $refund->attempt->market), dateForItsReaders($refund->created_at, 'j M, H:i')]) }}</p>
                    </div>
                    <b class="k-num k-unanswered__sum">{{ amountWithCode(amount: $refund->amount, currencyCode: $refund->currency) }}</b>
                </header>
                <x-k.facts :items="[
                    [translate('why_it_waits'), translate($refund->state === RefundState::CLAIMED ? 'the_gateway_cannot_give_this_back' : 'the_gateway_never_said_whether_it_gave_this_back')],
                    [translate('order'), $refund->order_id ?? translate('none')],
                    [translate('number_at_the_gateway'), $refund->attempt->provider_reference ?? translate('none')],
                    [translate('reason'), $refund->reason ?? translate('none')],
                ]" />
                @if ($refunds->mayClose(refund: $refund))
                    <details class="k-account__keys">
                        <summary>{{ translate('write_down_what_happened') }}</summary>
                        <form action="{{ route('admin.payments.gateways.refunds.close', ['refund' => $refund->id]) }}" method="post" autocomplete="off">
                            @csrf
                            <x-k.field :label="translate('did_the_customer_get_this_money_back')" :for="'given-' . $refund->id" required>
                                <select class="form-control" id="given-{{ $refund->id }}" name="was_given_back" required>
                                    <option value="">{{ translate('choose') }}</option>
                                    <option value="1">{{ translate('yes_the_customer_got_it_back') }}</option>
                                    <option value="0">{{ translate('no_and_this_refund_is_closed') }}</option>
                                </select>
                            </x-k.field>
                            <x-k.field :label="translate('write_what_shows_it_such_as_the_number_of_the_transfer')" :for="'evidence-' . $refund->id" required><input class="form-control" id="evidence-{{ $refund->id }}" name="evidence" maxlength="191" required></x-k.field>
                            <x-k.step-up id="close-{{ $refund->id }}" class="k-pay-sure" />
                            <x-k.button type="submit" variant="primary">{{ translate('write_it_down') }}</x-k.button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <x-k.empty scene="rings_apart" :title="translate('no_refund_waits_for_you')" :text="translate('a_refund_a_gateway_cannot_finish_is_shown_here')" />
        @endforelse
        <div class="k-pager">{!! $waiting->links() !!}</div>
    </div>
@endsection
