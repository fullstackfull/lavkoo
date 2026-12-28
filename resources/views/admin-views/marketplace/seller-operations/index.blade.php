@extends('layouts.admin.app')

@section('title', translate('seller_operations'))

@php
    $doors = ['issues' => ['issues', 'alert'], 'automation' => ['automation', 'bolt'], 'bulk_jobs' => ['bulk-jobs', 'layers'], 'keys' => ['integrations', 'key'], 'webhooks' => ['integrations', 'send'], 'staff' => ['team', 'customers']];
    $most = max(1, ...array_map(static fn (object $row): int => (int) $row->total, $issuesBySeller ?: [(object) ['total' => 1]]));
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('seller_operations')" :subtitle="translate('which_shop_needs_you_and_for_what')" />
        @include('admin-views.marketplace.seller-operations._nav')

        <div class="k-rounds">
            <section class="k-pane k-night k-stage k-rounds__call" aria-labelledby="waits-for-you">
                <h2 id="waits-for-you">{{ translate(empty($attention) ? 'nothing_waits_for_you' : 'it_waits_for_you') }}</h2>
                @if (empty($attention))
                    <p>{{ translate('detection_runs_hourly_and_writes_only_what_it_finds') }}</p>
                @endif
                {{-- What needs somebody, named and counted, and each line opens the page that can act on it. --}}
                @if (! empty($attention))
                    <ul>
                        @foreach ($attention as $item)
                            <li class="is-{{ $item['tone'] }}">
                                @if ($item['href'])<a href="{{ $item['href'] }}">@endif
                                    <b class="k-num">{{ number_format($item['count']) }}</b><span>{{ translate($item['label']) }}</span><x-k.icon name="chevron-end" directional :size="18" />
                                @if ($item['href'])</a>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="k-rounds__all" aria-label="{{ translate('all_there_is') }}">
                <h2 class="k-title">{{ translate('all_there_is') }}</h2>
                <ul>
                    @foreach ($doors as $key => [$route, $icon])
                        @php $state = $summary[$key] ?? ['installed' => false, 'label' => $key]; @endphp
                        <li>
                            <x-k.icon :name="$icon" :size="18" />
                            @if ($state['installed'])
                                <a href="{{ route('admin.marketplace.seller-operations.' . $route) }}">{{ translate($state['label']) }}</a><b class="k-num">{{ number_format($state['total']) }}</b>
                            @else
                                {{-- Said, never a zero: no table of rules is not the same as no rule stopped. --}}
                                <span>{{ translate($state['label']) }}</span><small>{{ translate('not_installed') }}</small>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <h2 class="k-title">{{ translate('webhook_deliveries_last_24h') }}</h2>
                @if (! $deliveryHealth['installed'])
                    <p class="k-rounds__quiet">{{ translate('not_installed') }}</p>
                @elseif (($deliveryHealth['delivered'] + $deliveryHealth['failed'] + $deliveryHealth['pending']) === 0)
                    <p class="k-rounds__quiet">{{ translate('nothing_was_sent_in_the_last_day') }}</p>
                @else
                    @include('admin-views.marketplace.partials.supply._sent-today', ['health' => $deliveryHealth])
                @endif
            </section>
        </div>

        <section class="k-worst">
            <h2 class="k-title">{{ translate('shops_with_open_issues') }}<small>{{ translate('ranked_by_what_is_worst_not_by_how_many') }}</small></h2>
            @if (empty($issuesBySeller))
                <x-k.empty scene="door_open" :title="translate('no_open_issues_on_any_shop')" :text="translate('detection_runs_hourly_and_writes_only_what_it_finds')" />
            @else
                <ol>
                    @foreach ($issuesBySeller as $row)
                        <li>
                            @include('admin-views.marketplace.partials._shop', ['shop' => $shops[$row->seller_id] ?? null, 'id' => $row->seller_id, 'href' => route('admin.marketplace.seller-operations.issues', ['seller_id' => $row->seller_id])])
                            <span class="k-worst__score" title="{{ translate('worst_score') }}"><small>{{ translate('worst_score') }}</small><span class="k-num">{{ $row->worst_score }} / 100</span></span>
                            <p>
                                <span class="k-worst__bar" style="--k-all: {{ round($row->total / $most * 100, 1) }}%; --k-bad: {{ round($row->critical / $most * 100, 1) }}%" aria-hidden="true"><i></i><u></u></span>
                                @if ((int) $row->critical > 0)<b>{{ translate('cannot_wait') }}: <span class="k-num">{{ number_format($row->critical) }}</span></b>@endif
                                <span>{{ translate('open_issues') }}: <span class="k-num">{{ number_format($row->total) }}</span></span>
                            </p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
@endsection
