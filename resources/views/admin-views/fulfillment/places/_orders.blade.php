{{-- The orders that stand still because the carrier does not know their place, and what one decision would let go on. --}}
@if ($byPlace->isEmpty())
    <x-k.empty scene="rings_link" :title="translate('places_no_order_waits')" :text="translate('places_no_order_waits_help')" />
@else
    <p class="k-trees__note">{{ translate('places_orders_go_on_help') }}</p>
    <section class="k-roads">
        @foreach ($byPlace as $placeId => $some)
            @php($place = $places[$placeId] ?? null)
            @php($answer = $place === null ? null : $answers[$placeId])
            <article class="k-roads__city">
                <div>
                    @if ($place)
                        <h3>{{ $place->names['ar'] ?? $place->name }} / <bdi dir="ltr">{{ $place->names['en'] ?? $place->name }}</bdi></h3>
                        <p>{{ implode(' / ', array_column($place->path, 'name')) }}</p>
                        <p><x-k.badge :tone="['served' => 'success', 'not_served' => 'danger', 'needs_link' => 'warning'][$answer->service->value] ?? 'neutral'">{{ translate('place_answer_' . $answer->service->value) }}</x-k.badge></p>
                        @if ($answer->service->value === 'needs_link')
                            <p>{{ translate('places_one_decision_lets_go') }}: <b class="k-num">{{ $some->count() }}</b></p>
                            <x-k.button icon="link" :href="$here('matching', ['place' => $place->id, 'under' => $place->parentId])">{{ translate('places_decide') }}</x-k.button>
                        @endif
                    @else
                        <h3>{{ translate('places_not_recognised') }}</h3>
                        <p>{{ translate('places_not_recognised_help') }}</p>
                    @endif
                </div>
                <ul>
                    @foreach ($some as $order)
                        <li><i class="k-match__thread" aria-hidden="true"></i>
                            <div><h4><a class="k-num" href="{{ route('admin.fulfillment-providers.fulfillments.show', $order['id']) }}">{{ $order['reference'] }}</a></h4><p>{{ $order['text'] }} <span>{{ $order['since']?->diffForHumans() }}</span></p></div><div></div></li>
                    @endforeach
                </ul>
            </article>
        @endforeach
    </section>
@endif
