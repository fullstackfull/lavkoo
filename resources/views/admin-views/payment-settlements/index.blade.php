@extends('layouts.admin.app')

@section('title', translate('settlements_of_the_gateways'))

@section('content')
    <x-k.area name="payment-settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="translate('settlements_of_the_gateways')" :subtitle="translate('what_each_payment_should_bring_and_what_really_came')" />
        @include('admin-views.payment-settlements.partials._ways', ['at' => 'payments'])

        @if ($asked->isOfATest)<p class="k-settle__test"><x-k.icon name="alert" :size="18" />{{ translate('these_payments_are_of_a_test_and_no_money_moved') }}</p>@endif

        @foreach ($sums as $currency => $sum)
            <dl class="k-settle__sums">
                <div><dt>{{ translate('expected_after_the_fees') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum['expected']->toFloat(), $currency) }}</dd></div>
                <div><dt>{{ translate('stated_by_the_provider') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum['stated']->toFloat(), $currency) }}</dd></div>
                <div><dt>{{ translate('received_by_the_bank') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum['arrived']->toFloat(), $currency) }}</dd></div>
            </dl>
            @if ($sum['short']->isPositive())
                <p class="k-note">{{ translate('in_transfers_that_came_short_and_not_counted_as_received') }}: <bdi class="k-num" dir="ltr">{{ amountWithCode($sum['short']->toFloat(), $currency) }}</bdi></p>
            @endif
        @endforeach

        @include('admin-views.payment-settlements.partials._filters', ['action' => route('admin.payment-settlements.index'), 'hasStates' => true, 'searchHint' => translate('the_number_of_an_order_a_payment_a_statement_or_a_transfer')])

        @if ($payments->isEmpty())
            <x-k.empty scene="rings" :title="translate('no_payment_is_here')" :text="translate('a_payment_comes_here_when_a_customer_has_paid_through_a_gateway')" />
        @else
            <ul class="k-settle__payments">
                @foreach ($payments as $item)
                    @php
                        $standing = $standings[$item->id];
                        $difference = $standing->difference();
                        $currency = $item->settled_currency ?? $item->paid_currency;
                        $open = $item->differences->first(static fn ($row) => $row->state->needsAPerson());
                    @endphp
                    <li>
                        <div class="k-settle__who">
                            <a href="{{ route('admin.payment-settlements.show', $item->id) }}"><b>{{ $item->order_id ? translate('order') . ' ' . $item->order_id : $item->kind->inWords() }}</b></a>
                            <span>{{ $item->kind->inWords() }} · <time datetime="{{ $item->happened_on->toDateString() }}">{{ dateForItsReaders($item->happened_on, 'j M Y') }}</time></span>
                            <small><bdi>{{ $item->account?->label }}</bdi> · {{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $item->market) }}</small>
                        </div>
                        <dl class="k-settle__figures">
                            <div><dt>{{ $item->kind->value === 'collected' ? translate('the_customer_paid') : translate('amount') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($item->paid_amount, $item->paid_currency) }}</dd></div>
                            <div><dt>{{ translate('expected') }}</dt><dd class="k-num" dir="ltr">{{ $standing->expected === null ? '—' : amountWithCode($standing->expected->toFloat(), $currency) }}</dd></div>
                            <div><dt>{{ translate('real') }}</dt><dd class="k-num" dir="ltr">{{ $standing->real === null ? '—' : amountWithCode($standing->real->toFloat(), $currency) }}</dd></div>
                            <div @class(['is-apart' => $difference !== null && !$difference->isZero()])><dt>{{ translate('difference') }}</dt><dd class="k-num" dir="ltr">{{ $difference === null ? '—' : amountWithCode($difference->toFloat(), $currency) }}</dd></div>
                        </dl>
                        @include('admin-views.payment-settlements.partials._facts')
                        @if ($open || $standing->age() !== null || !$standing->held->isZero())
                            <p class="k-settle__why">
                                @if ($open)<x-k.badge :tone="$open->state->tone()">{{ $open->kind->inWords() }}</x-k.badge> <span>{{ $open->reason?->inWords() ?? $open->state->inWords() }}</span>@endif
                                @if ($standing->age() !== null)<span>{{ translate('days_late') }}: <b class="k-num">{{ $standing->age() }}</b></span>@endif
                                @if (!$standing->held->isZero())<span>{{ translate('held_by_the_provider') }}: <b class="k-num" dir="ltr">{{ amountWithCode($standing->held->toFloat(), $currency) }}</b></span>@endif
                                @if ($open?->responsible)<span>{{ translate('looked_after_by') }}: <bdi>{{ $open->responsible->name }}</bdi></span>@endif
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
            {{ $payments->links() }}
        @endif
    </div>
@endsection
