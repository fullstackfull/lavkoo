@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- Each one with what takes its place and whether anybody still calls it. --}}
<section class="k-pane k-reference">
    @forelse ($data['endpoints'] as $endpoint)
        <article class="k-leaves-us">
            @include('admin-views.telemetry.developer._endpoint-row', ['endpoint' => $endpoint + ['health' => ['measured' => false]]])
            <ul>
                <li>@if ($endpoint['replaced_by']){{ translate('use_this_instead') }} <code class="k-address" dir="ltr">{{ $endpoint['replaced_by'] }}</code>@else<b class="is-bad">{{ translate('nothing_is_named_that_takes_its_place') }}</b>@endif</li>
                @if ($endpoint['sunset_at'])<li>{{ translate('it_goes_on') }} <b>{{ dateForItsReaders(date: $endpoint['sunset_at'], format: 'j F Y') }}</b></li>@endif
                <li class="{{ ($endpoint['removal']['safe'] ?? null) === false ? 'is-bad' : '' }}">{{ Words::ofRemoval(removal: $endpoint['removal']) }}@isset($endpoint['removal']['hits']) ({{ number_format($endpoint['removal']['hits']) }})@endisset</li>
            </ul>
        </article>
    @empty
        <x-k.empty scene="candle_out" :title="translate('nothing_is_going_away')" :text="translate('an_endpoint_marked_with_apidoc_as_going_away_stands_here_with_what_takes_its_place_and_who_still_calls_it')" />
    @endforelse
</section>
