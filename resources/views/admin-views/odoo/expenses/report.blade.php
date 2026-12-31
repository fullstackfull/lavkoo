@extends('layouts.admin.app')

@use('App\Enums\Expenses\ExpenseCategory')
@use('App\Enums\Expenses\ExpenseNature')
@use('App\Enums\Expenses\ShareKind')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\Storefront\StorefrontChoice')

@section('title', translate('expense_report'))

@section('content')
    <x-k.area name="expenses" script />
    @php
        $money = static fn (mixed $amount): string => CostFormat::amount($amount, $sums['currency']);
        $list = static fn (array $asked): string => route('admin.odoo.expenses.index', ['country' => $country, 'from' => $from->toDateString(), 'to' => $to->toDateString()] + $asked);
        $largest = $sums['by_category'] === [] ? null : reset($sums['by_category']);
        $beside = [
            ['waits_and_is_not_counted_yet', $sums['waiting']], ['nobody_was_given_to_bear_it', $sums['undivided']], ['already_in_the_cost_of_sales', $sums['in_cost_of_sales']],
            ['may_be_in_the_cost_of_sales_already', $sums['unclear']], ['handed_to_other_companies', $sums['handed_on']], ['taken_over_from_other_companies', $sums['taken_over']],
        ];
    @endphp
    <div class="content container-fluid k-exp">
        <x-k.page-header :title="translate('expense_report')" :subtitle="dateForItsReaders($from, 'j M Y') . ' – ' . dateForItsReaders($to, 'j M Y')" :back="route('admin.odoo.expenses.index')" :back-label="translate('shop_expenses')" />
        <form method="GET" class="k-exp-ask">
            @if (count($countries) > 1)<select class="k-pick" name="country" aria-label="{{ translate('company') }}">@foreach ($countries as $one)<option value="{{ $one }}" @selected($one === $country)>{{ StorefrontChoice::nameOf(country: $one) }}</option>@endforeach</select>@endif
            @include('admin-views.operational-costs.partials._days', ['from' => $from->toDateString(), 'to' => $to->toDateString()])
            <button class="k-btn" type="submit">{{ translate('show') }}</button>
        </form>

        <section class="k-pane k-night k-stage k-exp-stage" aria-label="{{ translate('what_running_the_shop_cost') }}">
            <div class="k-exp-stage__said"><h2>{{ translate('what_running_the_shop_cost') }} ({{ StorefrontChoice::nameOf(country: $country) }})</h2>
                <p class="k-exp-stage__sum"><b class="k-num">{{ $money($sums['cost']) }}</b></p></div>
            @if ($largest?->isPositive())
                <ol class="k-exp-bars">
                    @foreach ($sums['by_category'] as $category => $cost)
                        <li style="--k-share: {{ $cost->isPositive() ? $cost->times(100)->dividedBy($largest, 6)->toScale(1) : 0 }}"><a href="{{ $list(['category' => $category]) }}">{{ ExpenseCategory::from($category)->label() }}</a><i aria-hidden="true"></i><b class="k-num">{{ $money($cost) }}</b></li>
                    @endforeach
                </ol>
            @endif
        </section>

        <div class="k-exp-two">
            <section><h2>{{ translate('beside_the_sum') }}</h2><p class="k-note">{{ translate('beside_the_sum_help') }}</p>
                <x-k.facts lines>
                    @foreach ($beside as [$name, $amount])@unless ($amount->isZero())<div><dt>{{ translate($name) }}</dt><dd class="k-num">{{ $money($amount) }}</dd></div>@endunless @endforeach
                    @foreach ($sums['not_costs'] as $nature => $amount)<div><dt>{{ ExpenseNature::from($nature)->label() }}</dt><dd class="k-num">{{ $money($amount) }}</dd></div>@endforeach
                    @if ($sums['unknown_rate'] > 0)<div><dt>{{ translate('expenses_without_a_known_rate') }}</dt><dd class="k-num">{{ $sums['unknown_rate'] }}</dd></div>@endif
                </x-k.facts></section>
            <section><h2>{{ translate('who_bears_it') }}</h2>
                @if ($sums['by_bearer'] === [])<p class="k-note">{{ translate('nothing_was_divided_yet') }}</p>
                @else<x-k.facts lines>@foreach ($sums['by_bearer'] as $bearer)<div><dt>{{ $bearer['kind'] === 'shop' ? (in_array($bearer['name'], $countries, true) ? StorefrontChoice::nameOf(country: $bearer['name']) : translate('another_company')) : $bearer['name'] }} <small>{{ ShareKind::from($bearer['kind'])->label() }}</small></dt><dd class="k-num">{{ $money($bearer['cost']) }}</dd></div>@endforeach</x-k.facts>@endif</section>
        </div>

        @if ($budgets->isNotEmpty())
            <section class="k-exp-plans"><h2>{{ translate('budgets') }}</h2>
                <ul>@foreach ($budgets as $line)<li @class(['is-late' => $line['is_over']])><span>{{ ExpenseCategory::tryFrom($line['budget']->category)?->label() ?? $line['budget']->category }} <small class="k-num">{{ $line['budget']->period }}</small></span>
                    <span class="k-exp-plans__bar" style="--k-share: {{ min(100, max(0, (float) $line['spent']->times(100)->dividedBy((string) $line['budget']->amount, 6)->toScale(1))) }}" aria-hidden="true"></span>
                    <b class="k-num">{{ $money($line['spent']) }}</b><small>{{ translate('of') }} <span class="k-num">{{ $money($line['budget']->amount) }}</span></small></li>@endforeach</ul></section>
        @endif

        @if ($profit)
            <section class="k-exp-margin"><h2>{{ translate('what_is_left_of_the_profit') }}</h2>
                <ol>
                    <li><span>{{ translate('profit_of_the_sales') }}</span><b class="k-num">{{ CostFormat::amount($profit['before'], $profit['currency']) }}</b></li>
                    <li><span>{{ translate('running_costs_of_all_companies') }}</span><b class="k-num">−{{ CostFormat::amount($profit['costs'], $profit['currency']) }}</b></li>
                    <li class="is-sum"><span>{{ $profit['open_questions'] === [] ? translate('left') : translate('left_so_far') }}</span><b class="k-num">{{ CostFormat::amount($profit['after'], $profit['currency']) }}</b></li>
                </ol>
                @if ($profit['open_questions'] !== [])<x-k.word tone="warning"><strong>{{ translate('this_is_not_final') }}</strong><ul>@foreach ($profit['open_questions'] as $question)<li>{{ translate($question) }}</li>@endforeach</ul></x-k.word>@endif
            </section>
        @endif
    </div>
@endsection
