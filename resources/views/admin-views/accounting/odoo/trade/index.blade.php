@extends('layouts.admin.app')

@use('App\Models\Odoo\TradeQuestion')
@use('App\Services\Odoo\Trade\Questions\TradeWords')

@section('title', translate('odoo_trade_title'))

@php
    $kinds = [
        TradeQuestion::KIND_TIE => ['name' => translate('odoo_trade_kind_tie'), 'icon' => 'help', 'look' => 'is-waiting'],
        TradeQuestion::KIND_CONFLICT => ['name' => translate('odoo_trade_kind_conflict'), 'icon' => 'info', 'look' => 'is-returned'],
        TradeQuestion::KIND_REFUSED => ['name' => translate('odoo_trade_kind_refused'), 'icon' => 'undo', 'look' => 'is-returned'],
    ];
    $of = ['scope' => $scope->id];
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_trade_title')" :subtitle="translate('odoo_trade_subtitle')" :back="route('admin.accounting.odoo.index')">
            @if ($sure->isNotEmpty())
                <x-slot:actions>
                    <form method="POST" action="{{ route('admin.accounting.odoo.trade.sure', $of) }}">
                        @csrf
                        @foreach ($sure as $id)<input type="hidden" name="questions[]" value="{{ $id }}">@endforeach
                        <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="check" :size="16" />{{ translate('odoo_trade_tie_sure') }} <span class="k-num">({{ $sure->count() }})</span></button>
                    </form>
                </x-slot:actions>
            @endif
        </x-k.page-header>
        @include('admin-views.accounting.odoo.trade._menu')

        <x-k.tabs :items="[
            ['label' => translate('odoo_trade_all'), 'href' => route('admin.accounting.odoo.trade.index', $of), 'count' => array_sum($counts), 'active' => $kind === ''],
            ...array_map(static fn (string $one): array => ['label' => $kinds[$one]['name'], 'href' => route('admin.accounting.odoo.trade.index', $of + ['kind' => $one]), 'count' => $counts[$one], 'active' => $kind === $one], array_keys($kinds)),
        ]" />

        @if ($questions->isEmpty())
            <x-k.empty scene="parcel" :title="translate('odoo_trade_nothing_waits')" :text="translate('odoo_trade_nothing_waits_help')" />
        @else
            <ol class="k-leaflets">
                @foreach ($questions as $question)
                    <li class="k-leaflet {{ $kinds[$question->kind]['look'] ?? '' }}" id="question-{{ $question->id }}">
                        <span class="k-leaflet__mark"><x-k.icon :name="$kinds[$question->kind]['icon'] ?? 'info'" :size="20" /></span>
                        <div class="k-leaflet__said">
                            <b><bdi>{{ $question->label ?: $question->local_id ?: $question->remote_id }}</bdi></b>
                            <p>{{ TradeWords::why($question->reason) }}</p>
                        </div>
                        <div class="k-leaflet__side">
                            <span>{{ $kinds[$question->kind]['name'] ?? '' }}</span>
                            @if ($question->remote_id > 0)<span>{{ translate('odoo_trade_number_there') }}: <bdi dir="ltr" class="k-num">{{ $question->remote_id }}</bdi></span>@endif
                            @if ($question->local_type === 'product')<a href="{{ route('admin.products.view', ['addedBy' => 'in-house', 'id' => $question->local_id]) }}">{{ translate('odoo_trade_number_here') }}: <bdi dir="ltr" class="k-num">{{ $question->local_id }}</bdi></a>@endif
                        </div>
                        @include('admin-views.accounting.odoo.trade._' . $question->kind)
                    </li>
                @endforeach
            </ol>
        @endif
        <div class="k-books__pages">{{ $questions->links() }}</div>
    </div>
@endsection
