{{-- What happened to the order, the latest first: what the marketplace and the shop did with it, and each change of its products. Expects $order and $sellerTimeline. --}}
@php
    use Illuminate\Support\Facades\Session;

    $comma = Session::get('direction') === 'rtl' ? '، ' : ', ';
    $icons = [
        'order_placed' => 'receipt', 'status_pending' => 'receipt', 'status_confirmed' => 'check', 'status_processing' => 'catalog', 'status_out_for_delivery' => 'truck', 'status_delivered' => 'home',
        'status_returned' => 'undo', 'status_failed' => 'alert', 'status_canceled' => 'close', 'delivery_man_assigned' => 'user', 'expected_delivery_date_changed' => 'calendar',
        'fulfillment_picked' => 'package', 'fulfillment_packed' => 'catalog', 'fulfillment_shipped' => 'truck', 'the_products_were_changed' => 'edit',
    ];
    $moments = collect($sellerTimeline['events'] ?? [])
        // An edit is told once, with the name of whoever made it.
        ->reject(static fn (array $event): bool => $event['key'] === 'order_edited' && $order?->orderEditHistory?->isNotEmpty())
        ->map(static fn (array $event): array => ['key' => $event['key'], 'at' => $event['at'], 'by' => ($event['actor'] ?? null) ? translate($event['actor']) : null, 'note' => $event['note'] ?? null])
        ->concat($order?->orderEditHistory?->map(static fn ($history): array => [
            'key' => 'the_products_were_changed', 'at' => $history?->created_at, 'by' => $history['edited_user_name'] . ' (' . translate($history['edit_by']) . ')', 'note' => null,
        ]) ?? [])
        ->sortBy(static fn (array $moment): int => (int) strtotime((string) $moment['at']))->reverse()->values();
@endphp
@if($moments->isNotEmpty())
    <section class="k-order__story" aria-labelledby="k-story-title">
        <h2 class="k-order__title" id="k-story-title">{{ translate('what_happened') }}</h2>
        <x-k.story>
            @foreach($moments as $moment)
                <x-k.moment :name="translate($moment['key'])" :icon="$icons[$moment['key']] ?? 'info'" :state="in_array($moment['key'], ['status_canceled', 'status_failed', 'status_returned'], true) ? 'bad' : ($loop->first ? 'now' : null)"
                            :when="dateForItsReaders($moment['at'], 'j F Y, g:i A') . ($moment['by'] ? $comma . $moment['by'] : '')">
                    @if ($moment['note'])<q dir="auto">{{ $moment['note'] }}</q>@endif
                </x-k.moment>
            @endforeach
        </x-k.story>
    </section>
@endif
