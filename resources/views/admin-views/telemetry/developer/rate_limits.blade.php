@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- The narrowest gate first, each as wide as what it lets through. An address without a limit of its own is not called unlimited: the one of the whole API still counts. --}}
@if ($data['limits'] === [])
    <section class="k-pane"><x-k.empty scene="hourglass" :title="translate('no_endpoint_has_a_limit_of_its_own')" :text="translate('only_the_limit_of_the_whole_api_counts_and_it_is_high')" /></section>
@else
    @php($widest = max(1, ...array_map(static fn (array $limit): float => $limit['requests'] / max(1, $limit['minutes']), array_values($data['limits']))))
    <section class="k-pane k-limits">
        @foreach ($data['limits'] as $limit)
            <article class="k-limit">
                <div class="k-limit__many">
                    <b class="k-num">{{ number_format($limit['requests']) }}</b>
                    <span>{{ trim(Words::ofLimit(requests: 0, minutes: $limit['minutes']), '0 ') }}</span>
                    <i aria-hidden="true" style="--k-share: {{ round(sqrt($limit['requests'] / max(1, $limit['minutes']) / $widest), 3) }}"></i>
                </div>
                <div>
                    @include('admin-views.telemetry.developer._limited', ['endpoints' => array_slice($limit['endpoints'], 0, 6)])
                    @if (count($limit['endpoints']) > 6)
                        <details class="k-unfold">
                            <summary>{{ translate('and_more') }}: <b class="k-num">{{ count($limit['endpoints']) - 6 }}</b></summary>
                            @include('admin-views.telemetry.developer._limited', ['endpoints' => array_slice($limit['endpoints'], 6)])
                        </details>
                    @endif
                </div>
            </article>
        @endforeach
    </section>
@endif
