{{-- What only a person can answer, the places that hold up the most orders first. --}}
<section class="k-pane k-night k-stage k-match__stands">
    <div><b class="k-num">{{ $questions->total() }}</b><span>{{ translate('places_waiting_for_a_decision') }}</span></div>
    <div><b class="k-num">{{ $figures['orders'] }}</b><span>{{ translate('places_orders_that_wait') }}</span></div>
    <p>{{ $figures['needed'] === 0 ? translate('places_nobody_needs_one_yet') : translate('places_settled_by_itself') . ': ' . percentInFigures(figure: (string) $figures['share_by_itself']) }}</p>
    @if ($figures['needed'] > 0)<p>{{ translate('places_needed') }}: {{ $figures['needed'] }}</p>@endif
</section>

@if ($sourceTrouble !== null)
    <div class="k-trees__trouble" role="status">
        <x-k.badge tone="warning">{{ translate('city_sync_' . $sourceTrouble->verdict) }}</x-k.badge>
        <p><b>{{ translate('places_the_list_could_not_be_used') }}</b> {{ translate('places_the_list_could_not_be_used_help') }}</p>
        <x-k.button variant="secondary" :href="$here('carriers')">{{ translate('places_see_the_list') }}</x-k.button>
    </div>
@endif

@if ($questions->isEmpty())
    <x-k.empty scene="rings_link" :title="translate($hasAWholeList ? 'places_nothing_to_decide' : 'places_no_whole_list_yet')" :text="translate($hasAWholeList ? 'places_nothing_to_decide_help' : 'places_no_whole_list_yet_help')" />
@else
    <section class="k-roads">
        @foreach ($questions as $question)
            @php($place = $places[$question->place_id] ?? null)
            @continue($place === null)
            <article class="k-roads__city">
                <div>
                    <h3>{{ $place->names['ar'] ?? $place->name }} / <bdi dir="ltr">{{ $place->names['en'] ?? $place->name }}</bdi></h3>
                    <p>{{ implode(' / ', array_column($place->path, 'name')) }} <span class="k-num">#{{ $place->id }}</span></p>
                    <p>
                        <x-k.badge tone="warning">{{ translate('place_question_' . $question->reason) }}</x-k.badge>
                        @if ($question->orders_waiting > 0)<x-k.badge tone="danger">{{ translate('city_orders_waiting') }}: {{ $question->orders_waiting }}</x-k.badge>@endif
                    </p>
                    <p>{{ translate('places_asked_since') }} {{ $question->asked_at?->diffForHumans() }}</p>
                    <x-k.button icon="link" :href="$here('matching', ['place' => $place->id, 'under' => $place->parentId])">{{ translate('places_decide') }}</x-k.button>
                </div>
                @php($some = array_slice($suggestions[$place->id] ?? [], 0, 3))
                @if ($some === [])
                    <p class="k-roads__none">{{ translate('place_question_missing_help') }}</p>
                @else
                    <ul>
                        @foreach ($some as $suggestion)
                            <li @class(['is-over' => $suggestion->wasRefused])>
                                <i class="k-match__thread" aria-hidden="true"></i>
                                @include('admin-views.fulfillment.places._their-place', ['row' => $suggestion->row, 'reasons' => $suggestion->reasons()])
                                <div class="k-roads__say"></div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @endforeach
        {{ $questions->links() }}
    </section>
@endif
