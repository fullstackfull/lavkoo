@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- One line for each version: as long as what stands under it, parted by who uses it. Not the plan but the calls decide whether one can go. --}}
@php
    $most = max(1, ...array_column(array_values($data['versions']), 'endpoints'));
    $colours = array_flip(['customer_app', 'vendor_app', 'delivery_app', 'admin', 'partner', 'unclassified']);
    $versions = collect($data['versions'])->sortBy(static fn (array $info, string $version): int => $version === 'unversioned' ? 1 : 0);
@endphp
<section class="k-pane k-versions">
    @foreach ($versions as $version => $info)
        <article>
            <h2>@if ($version === 'unversioned'){{ translate('without_a_version') }}@else<bdi class="k-versions__name">{{ $version }}</bdi>@endif <small>{{ translate('endpoints') }}: <b class="k-num">{{ number_format($info['endpoints']) }}</b></small></h2>
            <div class="k-versions__line">
                <div class="k-versions__bar" style="--k-share: {{ round($info['endpoints'] / $most, 3) }}" aria-hidden="true">
                    @foreach (collect($info['audiences'])->sortDesc() as $audience => $count)<i style="--k-part: {{ $count }}; --k-colour: var(--p-chart-{{ ($colours[$audience] ?? 5) + 1 }})"></i>@endforeach
                </div>
                <ul>
                    @foreach (collect($info['audiences'])->sortDesc() as $audience => $count)
                        <li style="--k-colour: var(--p-chart-{{ ($colours[$audience] ?? 5) + 1 }})">{{ Words::ofCaller(audience: $audience) }}: <b class="k-num">{{ number_format($count) }}</b></li>
                    @endforeach
                </ul>
                @if ($info['deprecated'])<p class="is-warned">{{ translate('going_away') }}: <b class="k-num">{{ $info['deprecated'] }}</b></p>@endif
            </div>
            <p class="k-versions__calls">
                @if ($info['traffic']['measured'] ?? false)
                    <b class="k-num">{{ number_format($info['traffic']['hits_30d']) }}</b>
                    <span>{{ $info['traffic']['hits_30d'] === 0 ? translate('nobody_calls_it_any_more') : translate('calls_in_30_days') }}</span>
                @else
                    <span>{{ translate('its_calls_are_not_counted') }}</span>
                @endif
            </p>
        </article>
    @endforeach
</section>
