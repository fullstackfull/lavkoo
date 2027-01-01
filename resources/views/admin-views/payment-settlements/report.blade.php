@php
    use App\Services\Payments\Settlements\Panel\ReportOfSettlements;
    use Carbon\CarbonImmutable;

    $companies = $choices->companies();
    $accounts = $choices->accounts()->pluck('label', 'id');
    $named = static fn (string $key): string => $key === '' ? translate('nobody_said') : match ($by) {
        'market' => $markets[$key] ?? $key,
        'company' => $companies[(int) $key] ?? $key,
        'account' => $accounts[(int) $key] ?? $key,
        'way' => translate('way_of_paying_' . $key),
        'month' => dateForItsReaders(CarbonImmutable::parse($key . '-01'), 'F Y'),
        default => Str::headline($key),
    };
    $question = array_filter(['market' => $asked->market, 'company' => $asked->company, 'gateway' => $asked->gateway, 'account' => $asked->account, 'currency' => $asked->currency, 'from' => $asked->from, 'until' => $asked->until, 'way' => $asked->way, 'programme' => $asked->programme]);
    $leading = static function (string $key) use ($by, $question): ?array {
        if ($key === '') {
            return null;
        }
        if ($by !== 'month') {
            return [$by => $key] + $question;
        }
        $month = CarbonImmutable::parse($key . '-01');

        return ['from' => max($question['from'] ?? '', $month->toDateString()), 'until' => min($question['until'] ?? '9999-12-31', $month->endOfMonth()->toDateString())] + $question;
    };
@endphp
@extends('layouts.admin.app')

@section('title', translate('report_of_the_gateways'))

@section('content')
    <x-k.area name="payment-settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="translate('settlements_of_the_gateways')" :subtitle="translate('what_was_collected_what_went_back_what_was_kept_and_what_really_arrived')" />
        @include('admin-views.payment-settlements.partials._ways', ['at' => 'report'])

        <nav class="k-settle__either" aria-label="{{ translate('parted_by') }}">
            @foreach (ReportOfSettlements::BY as $one)
                <a class="k-chip" href="{{ route('admin.payment-settlements.report', ['by' => $one] + $question) }}" @if ($one === $by) aria-current="true" @endif>{{ translate('parted_by_' . $one) }}</a>
            @endforeach
        </nav>

        @include('admin-views.payment-settlements.partials._filters', ['action' => route('admin.payment-settlements.report'), 'hasWays' => true])

        @if ($lines->isEmpty())
            <x-k.empty scene="rings" :title="translate('no_payment_is_here')" :text="translate('a_payment_comes_here_when_a_customer_has_paid_through_a_gateway')" />
        @else
            <ul class="k-settle__report">
                @foreach ($lines as $key => $line)
                    @php $to = $leading((string) $key); @endphp
                    <li>
                        <div class="k-settle__who">
                            @if ($to && $line->payments)<a href="{{ route('admin.payment-settlements.index', $to) }}"><b>{{ $named((string) $key) }}</b></a>@else<b>{{ $named((string) $key) }}</b>@endif
                            <dl class="k-settle__counts">
                                @if ($line->attempts !== null)<div><dt>{{ translate('attempts_to_pay') }}</dt><dd class="k-num">{{ $line->attempts }}</dd></div>@endif
                                <div><dt>{{ translate('payments_that_arrived') }}</dt><dd class="k-num">{{ $line->payments }}</dd></div>
                                <div><dt>{{ translate('orders') }}</dt><dd class="k-num">{{ $line->orders }}</dd></div>
                                @if ($line->waiting)<div><dt>{{ translate('not_decided_yet') }}</dt><dd class="k-num">{{ $line->waiting }}</dd></div>@endif
                            </dl>
                            @foreach ($line->waitingFor as $currency => $amount)<small>{{ translate('not_decided_yet') }}: <bdi class="k-num" dir="ltr">{{ amountWithCode($amount->toFloat(), $currency) }}</bdi></small>@endforeach
                        </div>
                        <div class="k-settle__moneys">
                            @foreach ($line->money as $currency => $sum)
                                <dl class="k-settle__figures">
                                    @foreach (['collected' => translate('collected'), 'given_back' => translate('refunded_to_customers'), 'fees' => translate('fees_and_their_tax'), 'arrived' => translate('received_by_the_bank'), 'owed' => translate('still_to_arrive')] as $name => $label)
                                        <div><dt>{{ $label }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sum[$name]->toFloat(), $currency) }}</dd></div>
                                    @endforeach
                                    <div @class(['is-apart' => $sum['differing'] > 0])><dt>{{ translate('do_not_agree') }}</dt><dd class="k-num">@if ($sum['differing'] && $to)<a href="{{ route('admin.payment-settlements.index', ['state' => 'differs'] + $to) }}">{{ $sum['differing'] }}</a>@else{{ $sum['differing'] }}@endif</dd></div>
                                </dl>
                                @if (!$sum['held']->isZero())<p class="k-note">{{ translate('held_by_the_provider') }}: <bdi class="k-num" dir="ltr">{{ amountWithCode($sum['held']->toFloat(), $currency) }}</bdi></p>@endif
                                @if ($sum['not_known'])<p class="k-note">{{ translate('payments_whose_fee_or_amount_nobody_knows_yet') }}: <b class="k-num">{{ $sum['not_known'] }}</b></p>@endif
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="k-note">{{ translate('a_fee_is_the_providers_own_figure_where_a_statement_gives_it_and_the_expected_one_elsewhere') }}</p>
        @endif
    </div>
@endsection
