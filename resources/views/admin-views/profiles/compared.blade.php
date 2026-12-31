@php
    use App\Services\Profiles\Credit\CreditFigures;
    use App\Services\Profiles\Credit\PeopleCompared;

    $names = ['name' => translate('name'), 'openings' => translate('times_a_link_was_opened'), 'orders' => translate('orders'), 'sales' => translate('paid_for_the_products'), 'back' => translate('orders_with_something_given_back'), 'new' => translate('new_customers'), 'again' => translate('customers_who_came_back')]
        + ($withEarnings ? ['earned' => translate('what_they_earned')] : []);
    $told = static fn (int|string|null $figure): string => match (true) {
        $figure === null => translate('nobody_counts_them'),
        $figure === PeopleCompared::FEW => translate('fewer_than') . ' ' . $least,
        default => number_format($figure),
    };
@endphp
@extends('layouts.admin.app')

@section('title', translate('compare_people'))

@section('content')
    <x-k.area name="people" />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('people_and_shops')" :subtitle="translate('who_brought_what_in_the_same_time')">
            <x-slot:actions>
                <form method="post" action="{{ route('admin.profiles.compared.export', ['days' => $days] + $sorting->inTheAddress()) }}" class="m-0">@csrf<button class="k-btn k-btn--secondary"><x-k.icon name="download" :size="16" /> {{ translate('this_table_as_a_file') }}</button></form>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.profiles._head', ['at' => 'compared'])

        <x-k.data-view class="k-people-compared" :searchable="false" :order="$sorting" :names="$names" :title="translate('compare_people')" :count="number_format($people->total())">
            <x-slot:quick>
                @foreach (CreditFigures::PERIODS as $period)<a @class(['k-quick', 'is-on' => $period === $days]) href="{{ route('admin.profiles.compared.index', ['days' => $period] + $sorting->inTheAddress()) }}" @if ($period === $days) aria-current="true" @endif>{{ countOf(of: 'day', count: $period) }}</a>@endforeach
            </x-slot:quick>
            @if ($people->isEmpty())
                <x-k.empty icon="user" :title="translate('nobody_shares_anything_yet')" :text="translate('a_person_stands_here_once_a_link_or_a_coupon_is_theirs')" />
            @else
                <table class="k-table k-table--folds">
                    <thead><tr>
                        @foreach ($names as $by => $name)<x-k.sort :order="$sorting" :by="$by" :class="$by === 'name' ? '' : 'k-table__num'">{{ $name }}</x-k.sort>@endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($people as $one)
                            <tr style="--k-share: {{ round($one['orders'] / $most * 100, 1) }}">
                                <td class="k-cell--grows"><a class="k-table__key" href="{{ route('admin.profiles.links.show', ['profile' => $one['profile']->id, 'days' => $days]) }}"><bdi>{{ $one['name'] }}</bdi></a><span class="k-table__under">{{ $one['type'] }}</span></td>
                                <td class="k-table__num" data-k-called="{{ $names['openings'] }}"><span @class(['k-num' => $one['openings'] !== null])>{{ $told($one['openings']) }}</span></td>
                                <td class="k-table__num k-people-compared__orders" data-k-called="{{ $names['orders'] }}"><span class="k-num">{{ number_format($one['orders']) }}</span></td>
                                <td class="k-table__num" data-k-called="{{ $names['sales'] }}">@forelse ($one['sales'] as $currency => $amount)<span class="k-num">{{ amountWithCode(amount: $amount, currencyCode: $currency) }}</span>@empty<span>{{ translate('nothing_yet') }}</span>@endforelse</td>
                                <td class="k-table__num" data-k-called="{{ $names['back'] }}"><span class="k-num">{{ number_format($one['back']) }}</span></td>
                                <td class="k-table__num" data-k-called="{{ $names['new'] }}"><span @class(['k-num' => is_int($one['new'])])>{{ $told($one['new']) }}</span></td>
                                <td class="k-table__num" data-k-called="{{ $names['again'] }}"><span @class(['k-num' => is_int($one['again'])])>{{ $told($one['again']) }}</span></td>
                                @if ($withEarnings)<td class="k-table__num" data-k-called="{{ $names['earned'] }}">@forelse ($one['earned'] as $currency => $amount)<span class="k-num">{{ amountWithCode(amount: $amount, currencyCode: $currency) }}</span>@empty<span>{{ translate('nothing_yet') }}</span>@endforelse</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-slot:pager>{!! $people->links() !!}</x-slot:pager>
            @endif
        </x-k.data-view>
        <p class="k-people-compared__how">
            {{ translate('orders_that_were_cancelled_or_given_back_whole_are_not_in_the_sums') }}
            {{ translate('a_new_customer_made_the_first_order_here_through_this_person') }}
            {{ translate('guests_are_not_among_the_customers') }}
            @if ($withEarnings && $isTrial){{ translate('what_they_earned_is_a_trial_and_nobody_is_paid') }}@endif
        </p>
    </div>
@endsection
