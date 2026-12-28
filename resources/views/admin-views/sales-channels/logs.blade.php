@extends('layouts.admin.app')

@section('title', translate('Channel_API_Logs'))

@section('content')
    @php
        $prettyJson = static fn (mixed $value): string => (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $sourceIcon = static fn (?string $source): string => match ($source) {
            'webhook' => 'bolt',
            'notification' => 'bell',
            'poll' => 'repeat',
            'manual' => 'user',
            default => 'server',
        };
        $dayOf = static fn (?DateTimeInterface $moment): string => $moment === null ? '' : dateForItsReaders(date: $moment, format: 'j F Y');
        $isSifted = array_filter($filters) !== [];
        $slowest = max(1, (int) $logs?->max('duration_ms'));
    @endphp
    <x-k.area name="channels" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Channel_API_Logs')" :subtitle="translate('channel_api_logs_subtitle')" />
        @include('admin-views.sales-channels.partials._way', ['here' => 'logs'])

        <x-k.tabs class="mb-3" :items="[
            ['label' => translate('api_calls'), 'href' => route('admin.sales-channels.logs.index', ['tab' => 'api']), 'active' => $tab === 'api'],
            ['label' => translate('events'), 'href' => route('admin.sales-channels.logs.index', ['tab' => 'events']), 'active' => $tab === 'events'],
        ]" />

        <form method="GET" action="{{ route('admin.sales-channels.logs.index') }}" class="k-sift k-sift--open">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="k-sift__first">
                @if ($tab === 'api')
                    <label class="k-sift__find"><x-k.icon name="search" :size="19" /><input type="search" id="log-operation" name="operation" value="{{ $filters['operation'] }}" aria-label="{{ translate('operation') }}" placeholder="trendyol.orders"></label>
                    <select class="form-select" id="log-result" name="result" aria-label="{{ translate('result') }}">
                        <option value="">{{ translate('every_result') }}</option>
                        <option value="ok" @selected($filters['result'] === 'ok')>{{ translate('succeeded_only') }}</option>
                        <option value="failed" @selected($filters['result'] === 'failed')>{{ translate('failed_only') }}</option>
                    </select>
                    <select class="form-select" id="log-dry-run" name="dry_run" aria-label="{{ translate('dry_run_mode') }}">
                        <option value="">{{ translate('real_and_rehearsed') }}</option>
                        <option value="yes" @selected($filters['dry_run'] === 'yes')>{{ translate('rehearsals_only') }}</option>
                        <option value="no" @selected($filters['dry_run'] === 'no')>{{ translate('real_calls_only') }}</option>
                    </select>
                @else
                    <label class="k-sift__find"><x-k.icon name="search" :size="19" /><input type="search" id="log-event-type" name="event_type" value="{{ $filters['event_type'] }}" aria-label="{{ translate('event_type') }}" placeholder="order_package"></label>
                    <select class="form-select" id="log-source" name="source" aria-label="{{ translate('source') }}">
                        <option value="">{{ translate('every_source') }}</option>
                        @foreach ($sources as $source)<option value="{{ $source }}" @selected($filters['source'] === $source)>{{ $labels->eventSource($source) }}</option>@endforeach
                    </select>
                    <select class="form-select" id="log-outcome" name="outcome" aria-label="{{ translate('outcome') }}">
                        <option value="">{{ translate('every_outcome') }}</option>
                        @foreach ($outcomes as $outcome)<option value="{{ $outcome }}" @selected($filters['outcome'] === $outcome)>{{ $labels->eventOutcome($outcome) }}</option>@endforeach
                    </select>
                    <select class="form-select" id="log-note" name="note" aria-label="{{ translate('event_note') }}">
                        <option value="">{{ translate('event_note') }}: {{ translate('all') }}</option>
                        @foreach ($notes as $note)<option value="{{ $note }}" @selected($filters['note'] === $note)>{{ $labels->eventNote($note) }}</option>@endforeach
                    </select>
                @endif
                <select class="form-select" id="log-account" name="account" aria-label="{{ translate('channel_account') }}">
                    <option value="">{{ translate('all_accounts') }}</option>
                    @foreach ($accounts as $id => $name)<option value="{{ $id }}" @selected($filters['account'] === $id)>{{ $name }}</option>@endforeach
                </select>
                <x-k.button type="submit" variant="primary">{{ translate('filter') }}</x-k.button>
                @if ($isSifted)<a class="k-sift__none" href="{{ route('admin.sales-channels.logs.index', ['tab' => $tab]) }}">{{ translate('reset') }}</a>@endif
            </div>
        </form>

        @if ($tab === 'api')
            @forelse ($logs->groupBy(static fn ($log): string => $dayOf($log->created_at)) as $day => $calls)
                <section class="k-wire">
                    <h2>{{ $day }}</h2>
                    <ol>
                        @foreach ($calls as $log)
                            <li @class(['is-rehearsed' => $log->dry_run, 'is-lost' => ! $log->dry_run && ! $log->success])>
                                <time>{{ $log->created_at?->format('H:i:s') }}</time>
                                <i aria-hidden="true"></i>
                                <div>
                                    <h3><bdi>{{ $log->operation }}</bdi></h3>
                                    <p class="k-wire__line"><code>{{ $log->method }}</code> <bdi dir="ltr">{{ $log->url }}</bdi></p>
                                    @if ($log->error_message)<p class="k-wire__lost"><bdi>{{ $log->error_message }}</bdi></p>@endif
                                    <details>
                                        <summary>{{ translate('request_and_response') }}</summary>
                                        <h4>{{ translate('request') }}</h4>
                                        <pre dir="ltr">{{ $log->request_summary === null ? translate('nothing_was_kept') : $prettyJson($log->request_summary) }}</pre>
                                        <h4>{{ translate('response') }}</h4>
                                        <pre dir="ltr">{{ $log->response_summary ?: translate('nothing_was_kept') }}</pre>
                                        <p><bdi>{{ $log->correlation_id }}</bdi>@if ($log->request_id), <bdi>{{ $log->request_id }}</bdi>@endif</p>
                                    </details>
                                </div>
                                <div class="k-wire__said">
                                    <b>{{ $log->dry_run ? translate('rehearsal') : ($log->response_status ?? translate('no_response')) }}</b>
                                    @if ($log->duration_ms !== null)<span class="k-wire__long" style="--k-long: {{ round(min(1, $log->duration_ms / $slowest), 3) }}"><bdi>{{ $log->duration_ms . ' ms' }}</bdi></span>@endif
                                    @if ($log->account_id)<small><bdi>{{ $accounts->get($log->account_id) ?? '#' . $log->account_id }}</bdi></small>@endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @empty
                @if (array_filter($filters))
                    <x-k.empty scene="search_none" :title="translate('no_api_call_matches_the_filters')" :text="translate('no_api_call_matches_the_filters_help')">
                        <x-slot:action><x-k.button :href="route('admin.sales-channels.logs.index', ['tab' => 'api'])">{{ translate('reset') }}</x-k.button></x-slot:action>
                    </x-k.empty>
                @else
                    <x-k.empty scene="rings_apart" :title="translate('no_api_calls_yet')" :text="translate('no_channel_api_calls_yet_help')" />
                @endif
            @endforelse
            @if ($logs->hasPages())<div class="mt-4">{{ $logs->links() }}</div>@endif
        @else
            @forelse ($events->groupBy(static fn ($event): string => $dayOf($event->received_at ?? $event->created_at)) as $day => $arrivals)
                <section class="k-wire">
                    <h2>{{ $day }}</h2>
                    <ol>
                        @foreach ($arrivals as $event)
                            <li @class(['is-heard', 'is-lost' => $event->outcome === 'failed', 'is-asking' => $event->outcome === 'needs_review'])>
                                <time>{{ ($event->received_at ?? $event->created_at)?->format('H:i:s') }}</time>
                                <i aria-hidden="true"><x-k.icon :name="$sourceIcon($event->source)" :size="17" /></i>
                                <div>
                                    <h3><bdi>{{ $event->event_type }}</bdi></h3>
                                    <p>{{ $labels->eventSource($event->source) }}@if ($event->external_reference), <bdi>{{ $event->external_reference }}</bdi>@endif</p>
                                    @if ($event->occurred_at)<p>{{ translate('occurred') }}: {{ dateForItsReaders(date: $event->occurred_at, format: 'j F Y, H:i:s') }}</p>@endif
                                    <details>
                                        <summary>{{ translate('stored_details') }}</summary>
                                        <pre dir="ltr">{{ $event->payload === null ? translate('nothing_was_kept') : $prettyJson($event->payload) }}</pre>
                                    </details>
                                </div>
                                <div class="k-wire__said">
                                    <b>{{ $labels->eventOutcome($event->outcome) }}</b>
                                    @if ($event->outcome_note)<span>{{ $labels->eventNote($event->outcome_note) }}</span>@endif
                                    @if ($event->account_id)<small><bdi>{{ $accounts->get($event->account_id) ?? '#' . $event->account_id }}</bdi></small>@endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @empty
                @if (array_filter($filters))
                    <x-k.empty scene="search_none" :title="translate('no_event_matches_the_filters')" :text="translate('no_event_matches_the_filters_help')">
                        <x-slot:action><x-k.button :href="route('admin.sales-channels.logs.index', ['tab' => 'events'])">{{ translate('reset') }}</x-k.button></x-slot:action>
                    </x-k.empty>
                @else
                    <x-k.empty scene="hourglass" :title="translate('no_events_yet')" :text="translate('no_channel_events_yet_help')" />
                @endif
            @endforelse
            @if ($events->hasPages())<div class="mt-4">{{ $events->links() }}</div>@endif
        @endif
        <p class="k-underword">{{ translate('channel_logs_are_redacted_note') }}</p>
    </div>
@endsection
