{{-- The goods of this order that are on their way back, and the place to receive them. Expects $order and $mayWork. --}}
@use('App\Services\Marketplace\GoodsThatCameBack')
@use('App\Services\Marketplace\ReturnsOfAShop')
@php($returning = app(ReturnsOfAShop::class)->ofAnOrder(sellerId: (int) $order['seller_id'], orderId: (int) $order['id']))
@if ($returning->isNotEmpty())
    <section class="k-order__returning" aria-labelledby="k-returning-title">
        <h2 class="k-order__title" id="k-returning-title">{{ translate('what_comes_back_from_this_order') }}</h2>
        <ul>
            @foreach ($returning as $return)
                <li>
                    <p>
                        <b dir="auto">{{ $return->product_name ?? translate($return->product_id ? 'product' : 'the_whole_order') }}</b>
                        <span>{{ translate('pieces') }}: <span class="k-num">{{ $return->qty }}</span></span>
                        <em>{{ translate(match ($return->status) {
                            'in_transit' => 'on_the_way_back',
                            'received' => 'came_and_stays_off_the_shelf',
                            'restocked' => 'back_on_the_shelf',
                            'rejected' => 'not_taken_back',
                            default => $return->created_by_type === GoodsThatCameBack::OPENED_BY ? 'with_whoever_carried_it' : 'still_with_the_customer',
                        }) }}</em>
                        @if ($return->note)<q dir="auto">{{ $return->note }}</q>@endif
                    </p>
                    @if ($return->isOpen() && $mayWork)
                        @if ($return->product_id)
                            @include('partials._receive-returned-goods', ['action' => route('vendor.orders.returned-goods.receive', $return->id), 'number' => $return->id])
                        @else
                            <form action="{{ route('vendor.orders.returned-goods.receive', $return->id) }}" method="post">
                                @csrf <button class="k-btn k-btn--primary">{{ translate('save_that_it_arrived') }}</button>
                            </form>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
