@extends('layouts.admin.app')

@section('title', translate('provider_api_logs'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_was_said_between_us')" :subtitle="translate('provider_api_logs_redaction_note')" :back="route('admin.fulfillment-providers.index')" />

        <form method="GET" action="{{ route('admin.fulfillment-providers.logs') }}" class="k-parcels__ask" role="search">
            <div class="k-parcels__find">
                <label class="visually-hidden" for="log-operation">{{ translate('operation') }}</label>
                <input class="form-control" id="log-operation" name="operation" value="{{ $filters['operation'] ?? '' }}" placeholder="order.create" list="operations-on-this-page">
                <datalist id="operations-on-this-page">@foreach (collect($logs->items())->pluck('operation')->unique() as $operation)<option value="{{ $operation }}"></option>@endforeach</datalist>
                <button class="k-round" type="submit" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="18" /></button>
            </div>
            <x-k.choose for="log-provider" look="words" :label="translate('provider')">
                <x-k.choice value="">{{ translate('all') }}</x-k.choice>
                @foreach ($providers as $provider)<x-k.choice :value="$provider->value">{{ config("fulfillment.providers.{$provider->value}.label") }}</x-k.choice>@endforeach
            </x-k.choose>
            <select class="form-select" id="log-provider" name="provider" onchange="this.form.requestSubmit()">
                <option value="">{{ translate('all') }}</option>
                @foreach ($providers as $provider)
                    <option value="{{ $provider->value }}" @selected(($filters['provider'] ?? '') === $provider->value)>{{ config("fulfillment.providers.{$provider->value}.label") }}</option>
                @endforeach
            </select>
            <x-k.choose for="log-result" look="words" :label="translate('result')">
                <x-k.choice value="">{{ translate('all') }}</x-k.choice>
                <x-k.choice value="failed">{{ translate('failed_only') }}</x-k.choice>
            </x-k.choose>
            <select class="form-select" id="log-result" name="result" onchange="this.form.requestSubmit()">
                <option value="">{{ translate('all') }}</option>
                <option value="failed" @selected(($filters['result'] ?? '') === 'failed')>{{ translate('failed_only') }}</option>
            </select>
            @if (array_filter($filters))<a class="k-btn k-btn--quiet k-btn--sm" href="{{ route('admin.fulfillment-providers.logs') }}"><x-k.icon name="close" :size="15" />{{ translate('reset') }}</a>@endif
        </form>

        @if ($logs->isEmpty())
            <x-k.empty scene="rings_link" :title="translate('no_api_calls_yet')" :text="translate('no_api_calls_yet_help')" />
        @else
            <div class="k-diary">
                @foreach (collect($logs->items())->groupBy(fn ($log) => $log->created_at?->toDateString() ?? '') as $day => $calls)
                    <section>
                        <h2>{{ $day === '' ? '—' : dateForItsReaders(\Illuminate\Support\Carbon::parse($day), 'l j F') }}<small>{{ translate('it_answered') }}: <span class="k-num">{{ $calls->where('success', true)->count() }}</span> · {{ translate('it_failed') }}: <span class="k-num">{{ $calls->where('success', false)->count() }}</span></small></h2>
                        <x-k.story>
                            @foreach ($calls as $log)
                                @include('admin-views.fulfillment.partials._call', ['whole' => true, 'day' => false])
                            @endforeach
                        </x-k.story>
                    </section>
                @endforeach
            </div>
            {{ $logs->links() }}
        @endif
    </div>
@endsection
