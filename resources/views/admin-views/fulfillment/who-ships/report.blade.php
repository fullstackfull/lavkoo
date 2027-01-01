@extends('layouts.admin.app')

@section('title', translate('report_by_company'))

@php
    use App\Services\Fulfillment\Report\KindOfService;
    use App\Services\Storefront\ProductCountry;

    $parcels = $rows->sum(static fn (array $row): int => $row['facts']->parcels);
    $none = translate('nothing');
    $words = ['delivered' => 'delivered', 'underway' => 'parcels_still_underway', 'returned' => 'came_back_after_delivery', 'refused' => 'came_back_undelivered', 'cancelled' => 'cancelled_parcels'];
@endphp

@section('content')
    <x-k.area name="dispatch" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('report_by_company')" :subtitle="translate('report_by_company_subtitle')" :back="route('admin.fulfillment-providers.who-ships.index')" :back-label="translate('who_ships_for_whom')" />

        <form method="GET" class="k-pane k-night k-stage k-span">
            <p class="k-span__sum"><b class="k-num">{{ number_format($parcels) }}</b><span>{{ translate('parcels_in_these_days') }}</span></p>
            <div class="k-span__asks">
                <label><span>{{ translate('shop_of_the_account') }}</span><select class="form-select" name="market">@foreach ($markets as $one)<option value="{{ $one }}" @selected($one === $market)>{{ ProductCountry::label(country: $one) }}</option>@endforeach</select></label>
                <label><span>{{ translate('kind_of_service') }}</span><select class="form-select" name="kind">@foreach (KindOfService::cases() as $one)<option value="{{ $one->value }}" @selected($one === $kind)>{{ translate($one->labelKey()) }}</option>@endforeach</select></label>
                <label><span>{{ translate('from') }}</span><input class="form-control" type="date" name="from" value="{{ $from->toDateString() }}"></label>
                <label><span>{{ translate('until') }}</span><input class="form-control" type="date" name="until" value="{{ $until->toDateString() }}"></label>
                <x-k.button variant="primary" type="submit">{{ translate('show') }}</x-k.button>
            </div>
        </form>

        @if ($rows->isEmpty())
            <x-k.empty icon="truck" :title="translate('no_parcels_in_these_days')" :text="translate('choose_other_days_or_another_service')" />
        @else
            <ul class="k-reckoning">
                @foreach ($rows as $row)
                    @php $facts = $row['facts']; @endphp
                    <li class="k-pane">
                        <header>
                            <h2>{{ $row['name'] }}</h2>
                            <p>{{ strtr(translate('parcels_and_orders'), [':parcels' => number_format($facts->parcels), ':orders' => number_format($facts->orders())]) }}</p>
                        </header>
                        <div class="k-reckoning__bar" aria-hidden="true">@foreach ($row['shares'] as $share => $number)<i class="is-{{ $share }}" style="--k-parcels: {{ $number }}"></i>@endforeach</div>
                        <ul class="k-reckoning__shares">@foreach ($row['shares'] as $share => $number)<li class="is-{{ $share }}"><b class="k-num">{{ number_format($number) }}</b> {{ translate($words[$share]) }}</li>@endforeach</ul>
                        <dl>
                            @if ($mayReadCosts)<div><dt>{{ translate('cost_of_an_order') }}</dt><dd>@forelse ($row['cost'] as $cost)<span class="k-num">{{ $cost['written'] }}</span>@if ($cost['isEstimate'])<small>{{ translate('partly_an_estimate') }}</small>@endif @empty<span>{{ translate('not_known') }}</span>@endforelse</dd></div>@endif
                            <div><dt>{{ translate('mean_time_to_the_door') }}</dt><dd>@if ($facts->meanHours() === null){{ translate('not_known') }}@else<span>{{ strtr(translate($facts->meanHours() < 48 ? 'so_many_hours' : 'so_many_days'), [':number' => round($facts->meanHours() < 48 ? $facts->meanHours() : $facts->meanHours() / 24, 1)]) }}</span>@endif</dd></div>
                            <div><dt>{{ translate('late_parcels') }}</dt><dd>@if ($facts->promised === 0){{ translate('no_day_was_promised') }}@else<span>{{ strtr(translate('so_many_of_so_many'), [':number' => $facts->late, ':all' => $facts->promised]) }}</span>@endif</dd></div>
                            <div><dt>{{ translate('cash_it_still_owes') }}</dt><dd><span class="k-num">{{ sideBySide($row['waiting']) ?: $none }}</span>@if ($facts->cashNobodyToldOf > 0)<small>{{ strtr(translate('so_many_parcels_it_has_not_told_of'), [':number' => $facts->cashNobodyToldOf]) }}</small>@endif</dd></div>
                            @if ($mayReadCosts)<div><dt>{{ translate('open_differences') }}</dt><dd @class(['is-open' => $facts->openDifferences > 0])><span class="k-num">{{ sideBySide($row['differences']) ?: $none }}</span>@if ($facts->openDifferences > 0)<small>{{ strtr(translate('in_so_many_parcels'), [':number' => $facts->openDifferences]) }}</small>@endif</dd></div>@endif
                            @if ($mayReadCosts)<div><dt>{{ translate('fees_of_no_parcel') }}</dt><dd><span class="k-num">{{ sideBySide($row['fees']) ?: $none }}</span></dd></div>@endif
                            @if ($mayReadCosts && $row['storage'] !== [])<div><dt>{{ translate('storage_these_parcels_bear') }}</dt><dd><span class="k-num">{{ sideBySide($row['storage']) }}</span></dd></div>@endif
                        </dl>
                        @if ($mayReadCosts && $facts->withoutACost > 0)<p class="k-note">{{ strtr(translate('so_many_parcels_have_no_cost_yet'), [':number' => $facts->withoutACost]) }}</p>@endif
                    </li>
                @endforeach
            </ul>
            <p class="k-note">{{ translate('the_report_changes_no_rule') }}</p>
        @endif
    </div>
@endsection
