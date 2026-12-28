{{--
    Network: a pipe for every way in and out, as thick as what passes through it, and what got lost on the way falling out below. Then who is
    connected, and how often something had to be sent twice.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    $interfaces = $panel['interfaces'];
    $dns = $panel['dns'];
    $value = fn ($metric) => $metric?->isOk() && is_numeric($metric->value) ? (float) $metric->value : null;
    $pipes = collect($interfaces['cards'] ?? [])->map(function (array $card) use ($value) {
        $in = $value($card['rates']['rx_bytes_per_s'] ?? null); $out = $value($card['rates']['tx_bytes_per_s'] ?? null);
        $lost = collect(['rx_errors', 'tx_errors', 'rx_dropped', 'tx_dropped'])->map(fn (string $name) => $value($card['metrics'][$name] ?? null))->filter(fn ($lost) => $lost !== null);

        return $card + ['in' => $in, 'out' => $out, 'lost' => $lost->isEmpty() ? null : (int) $lost->sum(), 'isUp' => $card['link']?->isOk() ? $card['link']->value === 'up' : null];
    });
    $most = max((float) $pipes->max('in'), (float) $pipes->max('out'), 1);
    $thick = fn (?float $rate) => $rate ? max(8, (int) round(sqrt($rate / $most) * 54)) : 4;
    [$quiet, $carrying] = $pipes->partition(fn (array $pipe) => $pipe['isUp'] === false || ($pipe['in'] === 0.0 && $pipe['out'] === 0.0));
    $tcp = collect($panel['tcp']['groups'])->keyBy('key');
    $again = $value($tcp['retransmissions']['metrics']['tcp_retrans_pct'] ?? null);
@endphp

@include('admin-views.monitoring.partials._faults')
@if ($panel['series']['state'] !== 'ok')
    <x-mon.missing :state="$panel['series']['state']" :title="translate('the_stored_history_for_this_section_could_not_be_read')" :note="$panel['series']['note']" />
@endif

@if ($interfaces['state'] === 'ok')
    <section class="k-pipes k-pane k-night k-stage" aria-label="{{ translate('what_passes_through_the_network_now') }}">
        <div class="k-pipes__ends" aria-hidden="true"><span>{{ translate('customers') }}</span><span>{{ translate('the_shop') }}</span></div>
        @foreach ($carrying as $pipe)
            <article class="k-pipe">
                <h2>{{ translate('connection') }} <code dir="ltr">{{ $pipe['label'] }}</code></h2>
                @foreach (['in' => ['comes_in', 'rx_bytes_per_s'], 'out' => ['goes_out', 'tx_bytes_per_s']] as $way => [$word, $name])
                    <div class="k-pipe__way is-{{ $way }} {{ $pipe[$way] === null ? 'is-unread' : '' }}" style="--k-thick: {{ $thick($pipe[$way]) }}px">
                        <span>{{ translate($word) }}</span><i aria-hidden="true"></i>
                        <b>@if ($pipe[$way] === null){{ InWords::missing(state: ($pipe['rates'][$name] ?? null)?->state) }}@else<span class="k-num">{{ InWords::reading(metric: $pipe['rates'][$name])[0] }}</span> <small>{{ InWords::reading(metric: $pipe['rates'][$name])[1] }}</small>@endif</b>
                    </div>
                @endforeach
                <p class="k-pipe__lost" @if ($pipe['lost']) data-tone="bad" @endif>
                    {{ $pipe['lost'] === null ? translate('whether_something_gets_lost_is_not_measured') : ($pipe['lost'] === 0 ? translate('nothing_got_lost_since_the_last_reading') : strtr(translate('lost_on_the_way_:count'), [':count' => InWords::figure(value: $pipe['lost'])])) }}
                </p>
            </article>
        @endforeach
        @if ($quiet->isNotEmpty())<p class="k-pipes__quiet">{{ translate('nothing_passes_through') }}: @foreach ($quiet as $pipe)<code dir="ltr">{{ $pipe['label'] }}</code>@endforeach</p>@endif
    </section>
@else
    <x-mon.missing :state="$interfaces['state']" :title="translate('what_passes_through_the_network_now')" :note="$interfaces['note']" :remedy="$interfaces['remedy']" :source="$interfaces['source']" />
@endif

<section class="k-mr-facts">
    @php
        $facts = [
            [$tcp['connections']['metrics']['tcp_established'] ?? null, 'connections_open_now', false],
            [$tcp['retransmissions']['metrics']['tcp_retrans_pct'] ?? null, 'had_to_be_sent_twice_because_it_got_lost', ($again ?? 0) >= 1],
            [$dns['metric'], 'until_the_name_of_the_shop_is_found', false],
        ];
    @endphp
    @foreach ($facts as [$metric, $word, $isBad])
        <div @if ($isBad) data-tone="bad" @endif><b class="{{ $metric?->isOk() ? 'k-num' : 'is-word' }}">{{ InWords::reads(metric: $metric) }}</b><span>{{ translate($word) }}</span>@unless ($metric?->isOk())<x-mon.server-says :note="$metric?->note" :remedy="$metric?->remedy" />@endunless</div>
    @endforeach
</section>

<section class="k-tides">
    @foreach ($carrying as $pipe)
        @foreach ($pipe['charts'] as $key => $chart)
            <x-mon.tide :range="$range" :chart="$chart" :name="ReadingNames::of(name: $key) . ($carrying->count() > 1 ? ' ' . $pipe['label'] : '')" />
        @endforeach
    @endforeach
    @foreach ($panel['tcp']['charts'] as $key => $chart)
        <x-mon.tide :range="$range" :chart="$chart" :name="ReadingNames::of(name: $key)" />
    @endforeach
    @if ($dns['metric']->isOk())<x-mon.tide :range="$range" :chart="$dns['chart']" :name="translate('until_the_name_of_the_shop_is_found')" />@endif
</section>

<div class="k-mr-folds">
    @foreach ($panel['tcp']['groups'] as $group)
        <x-mon.fold :title="translate('network_' . $group['key'])"><x-mon.readings :metrics="$group['metrics']" /></x-mon.fold>
    @endforeach
    <x-mon.fold :title="translate('every_connection_of_the_server')" :said="$pipes->count()">
        @foreach ($pipes as $pipe)
            <details class="k-mr-part is-plain">
                <summary><code dir="ltr">{{ $pipe['label'] }}</code><b>{{ $pipe['isUp'] === null ? InWords::missing(state: $pipe['link']?->state) : ($pipe['isUp'] ? translate('connected') : translate('switched_off')) }}</b></summary>
                <x-mon.readings :metrics="$pipe['rates'] + $pipe['metrics']" />
                @if ($quiet->contains('key', $pipe['key']))<div class="k-tides">@foreach ($pipe['charts'] as $key => $chart)<x-mon.tide :range="$range" :chart="$chart" :name="ReadingNames::of(name: $key)" />@endforeach</div>@endif
            </details>
        @endforeach
        @if ($interfaces['total'] > $interfaces['shown'])<p class="k-mr-lead">{{ strtr(translate('shown_:shown_of_:total'), [':shown' => $interfaces['shown'], ':total' => $interfaces['total']]) }}</p>@endif
    </x-mon.fold>
    @php $refusals = $panel['tcp']['connection_errors']; @endphp
    <x-mon.fold :title="translate('connections_that_were_refused')" :said="$refusals['state'] === 'ok' ? null : InWords::missing(state: $refusals['state'])"><x-mon.missing :state="$refusals['state']" :note="$refusals['note']" :remedy="$refusals['remedy']" :source="$refusals['source']" /></x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
