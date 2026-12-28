{{-- The moment an order is placed, the same for everybody: in the window of a guest on the home page, in that of a customer over the orders, and on the page of its own.
     $numbers: what was placed, $isNewCustomer: whether an account was opened with it, $titleId: what the window around it is called by; without it this is the page itself. --}}
@php
    $signedIn = auth('customer')->check();
    $goesByCourier = \App\Models\Order::whereIn('id', $numbers)->whereNotNull('shipping_address')->exists();
@endphp
<div class="lk-placed" data-lk-celebrate>
    <x-lk.scene name="rings_link" :height="150" early />
    <{{ isset($titleId) ? 'h2' : 'h1' }} class="lk-placed__title" @isset($titleId) id="{{ $titleId }}" @endisset>{{ $isNewCustomer ? translate('Order_placed_&_Account_Created_Successfully') : translate('Thank_you_for_your_purchase!') }}</{{ isset($titleId) ? 'h2' : 'h1' }}>
    <p class="lk-placed__text">{{ translate('the_shop_has_your_order_and_gets_it_ready') }}@if (!$signedIn) {{ translate('we_have_sent_the_details_to_your_email_too') }}@endif</p>

    @if (count($numbers) > 1)
        {{-- Every shop has an order of its own: one paper with a line for each, so that what happens next stays in sight. --}}
        <p class="lk-placed__text">{{ translate('every_shop_sends_its_own_order_so_each_has_its_number') }}</p>
    @endif
    <ul class="lk-placed__orders {{ count($numbers) > 1 ? 'is-many' : '' }}" aria-label="{{ count($numbers) > 1 ? translate('your_order_numbers') : translate('your_order_number') }}">
        @foreach ($numbers as $number)
            <li><x-lk.ticket :quiet="true">
                @if (count($numbers) === 1)<small>{{ translate('your_order_number') }}</small>@endif
                <button type="button" class="lk-placed__number click-to-copy-data-value" data-value="{{ $number }}" aria-label="{{ translate('copy') }}: {{ $number }}"><bdi class="order-id-text">{{ $number }}</bdi><x-lk.icon name="copy" size="18" /></button>
                <x-slot:stub><a class="lk-btn is-small" target="_blank" href="{{ route('generate-invoice', [$number]) }}" aria-label="{{ translate('invoice') }}: {{ $number }}">{{ translate('invoice') }}</a></x-slot:stub>
            </x-lk.ticket></li>
        @endforeach
    </ul>

    @if ($goesByCourier)
        <ol class="lk-placed__next" aria-label="{{ translate('what_happens_next') }}">
            <li class="is-now"><span aria-hidden="true"><x-lk.icon name="store" /></span>{{ translate('the_shop_gets_it_ready') }}</li>
            <li><span aria-hidden="true"><x-lk.icon name="truck" /></span>{{ translate('the_courier_sets_out_with_it') }}</li>
            <li><span aria-hidden="true"><x-lk.icon name="home" /></span>{{ translate('it_is_at_your_door') }}</li>
        </ol>
    @endif

    <div class="lk-placed__do">
        <x-lk.button kind="main" wide :href="$signedIn && $numbers ? route('track-order.order-wise-result-view', ['order_id' => last($numbers)]) : route('track-order.index')">{{ translate('follow_the_order') }}</x-lk.button>
        <x-lk.button kind="text" :href="route('home')">{{ translate('continue_Shopping') }}</x-lk.button>
    </div>
</div>
