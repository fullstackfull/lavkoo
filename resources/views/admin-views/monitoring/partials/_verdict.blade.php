{{--
    How the platform is, in one sentence, and how far that sentence can be trusted: how many signals are measured, and when the last reading
    arrived. A collector that died makes every line flat and every alarm quiet, which looks exactly like a calm shop.
    The script puts the same sentences in their place again (`data-mon`); on the overview the platform's own pulse runs under them.
--}}
@php
    $said = $pulse['said'];
    $self = $pulse['self'] ?? $self;
    $score = ($pulse['status'] ?? 'unknown') === 'unknown' ? null : $pulse['score'];
@endphp
<section class="k-mr-verdict {{ $isWholeHouse ? 'is-large k-pane k-night k-stage' : '' }}" id="mon-status" data-state="{{ $pulse['status'] ?? 'unknown' }}">
    <div class="k-mr-verdict__said">
        <span class="k-mr-verdict__score" style="--k-score: {{ $score ?? 0 }}" @if ($score === null) data-none @endif>
            <svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="29" pathLength="100" /><circle cx="32" cy="32" r="29" pathLength="100" /></svg>
            <b class="k-num" data-mon="score">{{ $said['score'] }}</b>
        </span>
        <div>
            <strong data-mon="status">{{ $said['status'] }}</strong>
            <small data-mon="status-detail">
                @if (($pulse['status'] ?? null) === 'unknown')
                    {{ translate('monitoring_is_not_receiving_data_so_the_state_of_the_shop_is_unknown') }}
                @else
                    <span data-mon="coverage">{{ $said['coverage'] }}</span>
                @endif
            </small>
        </div>
    </div>
    <ul class="k-mr-verdict__self" id="mon-self">
        <li data-mon="self-collection" data-state="{{ ($self['collection_enabled'] ?? false) ? 'ok' : 'off' }}">{{ $said['self-collection'] }}</li>
        <li data-mon="self-gauges" data-state="{{ $self['gauges']['state'] ?? 'no_data' }}">{{ $said['self-gauges'] }}</li>
        <li data-mon="self-requests" data-state="{{ $self['requests']['state'] ?? 'no_data' }}">{{ $said['self-requests'] }}</li>
        <li class="k-mr-verdict__how"><details class="k-mr-why"><summary aria-label="{{ translate('what_the_server_says') }}"><x-k.icon name="help" :size="17" /></summary><div><span dir="ltr" lang="en" data-mon="self-buffer">{{ $self['buffer']['description'] ?? '' }}</span></div></details></li>
    </ul>
    @if ($isWholeHouse && ($panel['state'] ?? null) === 'ok')
        @include('admin-views.monitoring.partials._platform-pulse')
    @endif
</section>
