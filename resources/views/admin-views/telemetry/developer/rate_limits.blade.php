@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- The strictest first. An address without a limit of its own is not called unlimited: the one of the whole API still counts. --}}
@forelse ($data['limits'] as $limit)
    <section class="k-pane k-limit">
        <p class="k-limit__many"><b class="k-num">{{ $limit['requests'] }}</b><span>{{ trim(Words::ofLimit(requests: 0, minutes: $limit['minutes']), '0 ') }}</span></p>
        <div>
            <ul>
                @foreach (array_slice($limit['endpoints'], 0, 6) as $endpoint)
                    <li><code class="k-address" dir="ltr">{{ $endpoint }}</code></li>
                @endforeach
            </ul>
            @if (count($limit['endpoints']) > 6)
                <details>
                    <summary>{{ translate('and_more') }}: <b class="k-num">{{ count($limit['endpoints']) - 6 }}</b></summary>
                    <ul>
                        @foreach (array_slice($limit['endpoints'], 6) as $endpoint)
                            <li><code class="k-address" dir="ltr">{{ $endpoint }}</code></li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    </section>
@empty
    <section class="k-pane"><x-k.empty scene="hourglass" :title="translate('no_endpoint_has_a_limit_of_its_own')" :text="translate('only_the_limit_of_the_whole_api_counts_and_it_is_high')" /></section>
@endforelse
