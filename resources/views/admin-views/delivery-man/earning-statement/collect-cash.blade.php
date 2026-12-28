@extends('layouts.admin.app')

@section('title', translate('take_the_cash_of_the_rider') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    <x-k.area name="team" script />

    <div class="content container-fluid">
        @include('admin-views.delivery-man.partials._head')

        <div class="k-riders-file">
            @include('admin-views.delivery-man.partials._pass')
            <div class="k-riders-file__page">
                @include('admin-views.delivery-man.pages-inline-menu')

                <section class="k-hands">
                    <div class="k-hands__said">
                        <h2>{{ translate('count_it_first_then_write_the_sum') }}</h2>
                        <p>{{ translate('what_you_write_is_taken_off_the_cash_they_have_on_them_and_they_are_told') }}</p>
                        @include('admin-views.delivery-man.partials._satchel', ['isFull' => isset($riderAccount) ? $riderAccount->contains(static fn (array $line): bool => $line['cash_in_hand'] > 0) : (float) $deliveryMan->wallet?->cash_in_hand > 0])
                    </div>
                    @include('admin-views.delivery-man.partials._take-cash')
                </section>

                <section class="k-handed">
                    <h2>{{ translate('what_was_written_in_their_book') }}</h2>
                    @if (count($transactions) > 0)
                        <ol id="set-rows">
                            @foreach ($transactions as $transaction)
                                <li @class(['is-cash' => $transaction['transaction_type'] === 'cash_in_hand'])>
                                    <time datetime="{{ $transaction['created_at'] }}">{{ dateForItsReaders($transaction['created_at'], 'j F Y, g:i A') }}</time>
                                    <span>{{ match ($transaction['transaction_type']) {
                                        'cash_in_hand' => translate('cash_handed_over'),
                                        'deliveryman_charge' => translate('fee_of_a_delivery'),
                                        default => translate($transaction['transaction_type'] ?: 'amount'),
                                    } }}</span>
                                    <b class="k-num">{{ riderMoney(currencyCode: $transaction['currency_code'], amount: $transaction['credit']) }}</b>
                                </li>
                            @endforeach
                        </ol>
                        @if ($transactions->hasPages())<div class="k-pager"><span></span><div>{!! $transactions->links() !!}</div></div>@endif
                    @else
                        <p>{{ translate('nothing_was_handed_over_or_earned_yet') }}</p>
                    @endif
                </section>
            </div>
        </div>
    </div>
@endsection
