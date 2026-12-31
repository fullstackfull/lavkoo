@extends('layouts.seller.app')

@section('title', translate('nav_reconciliation'))

@php
    use App\Services\SellerCenter\Shell;

    $isOneCurrency = !isset($found['totals_refused_because']);
    $sum = static fn (string $side, string $figure): string => $isOneCurrency
        ? accountMoney(currencyCode: $currency, amount: $found[$side][$figure])
        : collect($found[$side . '_by_currency'])->map(static fn (array $of): string => accountMoney(currencyCode: $of['currency_code'], amount: $of[$figure]))->implode(translate('list_comma'));
    $gaps = ['lines_without_earning' => 'sold_and_delivered_but_no_earning_was_written', 'earnings_without_credit' => 'an_earning_was_written_but_did_not_reach_your_account'];
@endphp

@section('content')
    <x-k.page-header :title="translate('nav_reconciliation')" :subtitle="translate('does_what_you_sold_add_up_to_what_you_were_given')" />

    <article class="k-pane k-epistle {{ $found['reconciles'] === false ? 'is-high' : '' }}">
        <header>
            <x-k.scene name="receipt" :height="104" />
            <p class="k-epistle__when">{{ dateForItsReaders($found['from'], 'j F Y') }} – {{ dateForItsReaders($found['to'], 'j F Y') }}</p>
            @if ($found['reconciles'] !== null)<span class="k-epistle__stamp">{{ translate($found['reconciles'] ? 'it_adds_up' : 'something_is_missing') }}</span>@endif
        </header>
        <section>
            <form method="GET" class="k-receive">
                <x-k.field :label="translate('from')" for="window-from"><input type="date" class="form-control" id="window-from" name="from" value="{{ $found['from'] }}"></x-k.field>
                <x-k.field :label="translate('to')" for="window-to"><input type="date" class="form-control" id="window-to" name="to" value="{{ $found['to'] }}"></x-k.field>
                <button class="k-btn k-btn--secondary">{{ translate('show_them') }}</button>
            </form>
        </section>
        <section>
            <h2>{{ translate('from_the_sale_to_your_account') }}</h2>
            <x-k.facts lines>
                <div><dt>{{ translate('you_delivered') }}{{ translate('list_comma') }}{{ translate('orders') }}: <span class="k-num">{{ number_format($found['delivered']['orders']) }}</span></dt><dd class="k-num">{{ $sum('delivered', 'gross') }}</dd></div>
                <div><dt>{{ translate('commission') }}</dt><dd class="k-num">{{ $sum('recorded', 'commission') }}</dd></div>
                <div><dt>{{ translate('what_was_written_as_yours') }}</dt><dd class="k-num">{{ $sum('recorded', 'net') }}</dd></div>
                <div><dt>{{ translate('what_reached_your_account') }}</dt><dd class="k-num">{{ $sum('credited', 'amount') }}</dd></div>
            </x-k.facts>
        </section>
        @foreach ($gaps as $gap => $sentence)
            @continue($found['gaps'][$gap]['count'] === 0)
            <section>
                <h2>{{ translate($sentence) }}: <span class="k-num">{{ number_format($found['gaps'][$gap]['count']) }}</span></h2>
                <ul class="k-epistle__orders">
                    @foreach (collect($found['gaps'][$gap]['sample'])->pluck('order_id')->filter()->unique() as $orderId)
                        <li><a class="k-chip" @if ($orderUrl = Shell::route('seller.orders.show', $orderId)) href="{{ $orderUrl }}" @endif>{{ translate('order') }} <bdi class="k-num">{{ $orderId }}</bdi></a></li>
                    @endforeach
                </ul>
                <p class="k-epistle__quiet">{{ translate('write_to_the_administration_and_name_these_orders') }}</p>
            </section>
        @endforeach
    </article>
@endsection
