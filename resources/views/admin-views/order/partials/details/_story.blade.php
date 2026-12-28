{{-- What happened to the order, the latest first. Expects $order and $file. --}}
@php
    $comma = Session::get('direction') === 'rtl' ? '، ' : ', ';
    $told = [
        'pending' => ['receipt', translate('order_placed')], 'confirmed' => ['check', translate('confirmed')], 'processing' => ['catalog', translate('packaging')],
        'out_for_delivery' => ['truck', translate('out_for_delivery')], 'delivered' => ['home', translate('delivered')], 'returned' => ['undo', translate('returned')],
        'failed' => ['alert', translate('failed_to_deliver')], 'canceled' => ['close', translate('canceled')], '' => ['edit', translate('the_products_were_changed')],
    ];
    $photographs = $order->verificationImages && count($order->verificationImages) > 0 ? $order->verificationImages : null;
    $moments = $file->story(order: $order);
    $isShownWith = $photographs ? (int) $moments->search(static fn (array $moment): bool => $moment['status'] === 'delivered') : null;
@endphp
<section class="k-order__story" aria-labelledby="k-story-title">
    <h2 class="k-order__title" id="k-story-title">{{ translate('what_happened') }}</h2>
    <x-k.story>
        @foreach ($moments as $place => $moment)
            @php([$icon, $name] = $told[(string) $moment['status']] ?? ['info', translate(str_replace('_', ' ', $moment['status']))])
            <x-k.moment :name="$name" :icon="$icon" :state="in_array($moment['status'], ['canceled', 'failed', 'returned'], true) ? 'bad' : ($loop->first ? 'now' : null)"
                        :when="dateForItsReaders($moment['when'], 'j F Y, g:i A') . ($moment['by'] ? $comma . $moment['by'] : '')">
                @if ($moment['why'])<q dir="auto">{{ $moment['why'] }}</q>@endif
                @if ($place === $isShownWith)
                    <button type="button" class="k-order__films" data-bs-toggle="modal" data-bs-target="#order_verification_modal" aria-label="{{ translate('order_verification_images') }}">
                        @foreach ($photographs as $image)<img src="{{ getStorageImages(path: $image->image_full_url , type: 'backend-basic') }}" alt="" loading="lazy">@endforeach
                    </button>
                @endif
            </x-k.moment>
        @endforeach
    </x-k.story>
</section>
