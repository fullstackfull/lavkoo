{{-- The builder's promises that depend on the server: a scheduled publish needs the cron, the reach numbers need the rollup. Each failing row carries its own fix. --}}
<ul class="k-gauges">
    @foreach ($checks as $check)
        <li class="k-gauge {{ $check['ok'] ? '' : 'is-off' }}" data-check>
            <i aria-hidden="true"><x-k.icon :name="$check['ok'] ? 'check' : 'close'" :size="14" /></i>
            <div>
                <strong>{{ translate($check['label']) }}</strong>
                @if (!$check['ok'] && ($check['why'] ?? null))<p>{{ translate($check['why']) }}</p>@endif
                @if (!$check['ok'] && $check['fix'])<code dir="ltr">{{ $check['fix'] }}</code>@endif
            </div>
        </li>
    @endforeach
</ul>
