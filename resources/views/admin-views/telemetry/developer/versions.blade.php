@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- Not the plan but the calls decide whether a version can go. --}}
<ul class="k-versions">
    @foreach ($data['versions'] as $version => $info)
        <li class="k-pane">
            <header><h2 dir="ltr">{{ $version === 'unversioned' ? '—' : $version }}</h2>@if ($version === 'unversioned')<p>{{ translate('its_address_names_no_version') }}</p>@endif</header>
            <p class="k-versions__many">{{ translate('endpoints') }}: <b class="k-num">{{ number_format($info['endpoints']) }}</b>@if ($info['deprecated']) · {{ translate('going_away') }}: <b class="k-num">{{ $info['deprecated'] }}</b>@endif</p>
            <ul class="k-bars">
                @foreach (collect($info['audiences'])->sortDesc() as $audience => $count)
                    <li><span class="k-bars__name">{{ Words::ofCaller(audience: $audience) }}</span><b class="k-bars__value k-num">{{ $count }}</b><span class="k-bars__track"><i style="--k-share: {{ round($count / max(1, $info['endpoints']), 3) }}"></i></span></li>
                @endforeach
            </ul>
            <footer>
                @if ($info['traffic']['measured'] ?? false)
                    {{ translate('calls_in_30_days') }}: <b class="k-num">{{ number_format($info['traffic']['hits_30d']) }}</b>
                    @if ($info['traffic']['hits_30d'] === 0)<strong>{{ translate('nobody_calls_it_any_more') }}</strong>@endif
                @else
                    {{ translate('its_calls_are_not_counted') }}
                @endif
            </footer>
        </li>
    @endforeach
</ul>
