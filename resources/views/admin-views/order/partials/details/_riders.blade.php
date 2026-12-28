{{-- The people who could carry the order, with what each of them has in hand. Choosing one answers the field #addDeliveryMan, which sends it. Expects $order, $deliveryMen and $file. --}}
@php
    $inHand = $file->ordersInHand(riders: $deliveryMen);
    $goesTo = (string) data_get($order->shipping_address_data, 'phone');
    $isNear = static fn ($rider): bool => strlen((string) $rider['country_code']) > 1 && str_starts_with($goesTo, $rider['country_code']);
    $nearestFirst = $deliveryMen->sortBy([
        static fn ($one, $other): int => ($other['id'] == $order['delivery_man_id']) <=> ($one['id'] == $order['delivery_man_id']),
        static fn ($one, $other): int => $isNear($other) <=> $isNear($one),
        static fn ($one, $other): int => ($inHand[$one['id']] ?? 0) <=> ($inHand[$other['id']] ?? 0),
    ]);
@endphp
<x-k.dialog id="k-riders" :title="translate('Select_Deliveryman')" :lead="translate('the_order_goes_to_the_one_you_choose_at_once')">
    <div class="modal-body k-order__riders" data-k-riders="addDeliveryMan">
        @if ($deliveryMen->count() > 6)
            <input type="search" class="form-control" data-k-riders-search placeholder="{{ translate('look_for_a_name_or_a_phone') }}" aria-label="{{ translate('look_for_a_name_or_a_phone') }}">
        @endif
        @if ($deliveryMen->isEmpty())
            <x-k.empty scene="van" :title="translate('there_are_no_riders_yet')">
                @if (\App\Utils\Helpers::module_permission_check('people'))
                    <a class="k-btn k-btn--primary" href="{{ route('admin.delivery-man.add') }}">{{ translate('add_a_rider') }}</a>
                @endif
            </x-k.empty>
        @else
            <ul>
                @foreach($nearestFirst as $rider)
                    @php($hasOrders = (int) ($inHand[$rider['id']] ?? 0))
                    <li>
                        <button type="button" data-k-rider="{{ $rider['id'] }}" @if ($order['delivery_man_id'] == $rider['id']) aria-current="true" @endif>
                            <img src="{{ getStorageImages(path: $rider->image_full_url, type: 'backend-profile') }}" alt="" width="46" height="46" loading="lazy">
                            <span><b dir="auto">{{ $rider['f_name'] . ' ' . $rider['l_name'] }}</b> <bdi class="k-num" dir="ltr">{{ $rider['country_code'] . $rider['phone'] }}</bdi></span>
                            <span class="k-order__load">@if ($hasOrders){{ translate('in_hand') }}: <b class="k-num">{{ $hasOrders }}</b>@else{{ translate('is_free') }}@endif</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            <p class="k-note" data-k-riders-none hidden>{{ translate('nobody_has_this_name') }}</p>
        @endif
    </div>
</x-k.dialog>
