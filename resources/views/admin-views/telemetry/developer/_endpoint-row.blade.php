@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- One line of any list of endpoints. `usual` is the key every line of the list asks for; only what differs from it is said. --}}
@php($method = count($endpoint['methods']) > 3 ? 'ANY' : ($endpoint['methods'][0] ?? 'GET'))
@php($mechanism = $endpoint['auth']['required'] ? $endpoint['auth']['mechanism'] : (($endpoint['auth']['optional_auth'] ?? false) ? 'optional' : 'public'))
<a class="k-endpoint" href="{{ route('admin.developer.endpoint', ['id' => $endpoint['id']]) }}">
    @include('admin-views.telemetry.developer._verb', ['method' => $method])
    <span class="k-endpoint__says">
        @include('admin-views.telemetry.developer._address', ['path' => $endpoint['path']])
        @if ($endpoint['documented'])<small dir="auto">{{ $endpoint['summary'] }}</small>@endif
    </span>
    <span class="k-endpoint__marks">
        @if ($endpoint['deprecated'])<b class="is-going">{{ translate('it_will_go_away') }}</b>@endif
        @if (($usual ?? null) !== $mechanism)
            <span><x-k.icon :name="$mechanism === 'public' ? 'globe' : 'key'" :size="14" />{{ $mechanism === 'optional' ? translate('with_a_key_or_without') : Words::ofAuth(mechanism: $mechanism)['name'] }}</span>
        @endif
        @if (($endpoint['rate_limit']['requests'] ?? null) !== null)<span title="{{ translate('rate_limit') }}"><x-k.icon name="clock" :size="14" />{{ Words::ofLimit(requests: $endpoint['rate_limit']['requests'], minutes: $endpoint['rate_limit']['minutes']) }}</span>@endif
    </span>
    {{-- No call is not the same as no fault, so an endpoint nobody called shows neither a tick nor a zero. --}}
    <span class="k-endpoint__pulse" data-state="{{ $endpoint['health']['status'] ?? 'no_traffic' }}">
        @if ($endpoint['health']['measured'] ?? false)
            <b class="k-num">{{ number_format($endpoint['health']['hits']) }}</b>
            <small>@if ($endpoint['health']['error_rate'] > 0){{ translate('errors') }}: <bdi>{{ percentInFigures(figure: $endpoint['health']['error_rate']) }}</bdi>@else<bdi>{{ $endpoint['health']['p95'] !== null ? number_format($endpoint['health']['p95']) . ' ms' : '' }}</bdi>@endif</small>
        @else
            <small>{{ translate('no_calls') }}</small>
        @endif
    </span>
</a>
