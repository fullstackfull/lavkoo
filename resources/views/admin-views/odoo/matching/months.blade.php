@extends('layouts.admin.app')

@section('title', translate('odoo_matching_months'))

@section('content')
    <x-k.area name="matching" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_matching_months')" :subtitle="translate('odoo_matching_months_help')" />
        @include('admin-views.odoo.matching._way')

        @if ($scope === null)
            @include('admin-views.odoo.matching._nobody')
        @else
            @if ($isOn)
                <form method="post" action="{{ route('admin.accounting.odoo.matching.months.freeze', $scope->id) }}" class="k-pane k-match-freeze">
                    @csrf
                    <x-k.field :label="translate('odoo_matching_month')" for="month" :hint="translate('odoo_matching_freeze_help')" required>
                        <select class="form-control" id="month" name="month" required>@foreach (range(0, 11) as $back)<option value="{{ $before->subMonths($back)->format('Y-m') }}">{{ dateForItsReaders($before->subMonths($back), 'F Y') }}</option>@endforeach</select>
                    </x-k.field>
                    <x-k.button type="submit" variant="primary" icon="lock">{{ translate('odoo_matching_compare_and_freeze') }}</x-k.button>
                </form>
            @else
                <x-k.word tone="warning">{{ translate('matching_is_off_for_this_company') }}</x-k.word>
            @endif

            @if ($months->isEmpty())
                <x-k.empty scene="hourglass" :title="translate('no_month_was_frozen_yet')" />
            @else
                <ol class="k-match-months">
                    @foreach ($months as $closing)
                        <li class="is-{{ $closing->state }}">
                            <a href="{{ route('admin.accounting.odoo.matching.months.show', $closing->id) }}"><b>{{ dateForItsReaders($closing->period_from, 'F Y') }}</b><small>{{ translate('odoo_matching_version') }} <span class="k-num">{{ $closing->version }}</span></small><small>{{ dateForItsReaders($closing->cut_at, 'j M Y, g:i A') }}</small></a>
                            <x-k.badge :tone="['approved' => 'success', 'asked' => 'warning', 'frozen' => 'info'][$closing->state] ?? 'neutral'">{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'month', code: $closing->state) }}</x-k.badge>
                            <span>@if ($closing->blockers === []){{ translate('odoo_matching_nothing_stands_in_the_way') }}@else{{ translate('odoo_matching_what_stands_in_the_way') }}: <b class="k-num">{{ array_sum(array_column($closing->blockers, 'count')) }}</b>@endif</span>
                        </li>
                    @endforeach
                </ol>
                <div class="k-pager">{!! $months->links() !!}</div>
            @endif
        @endif
    </div>
@endsection
