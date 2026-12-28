{{-- Said once, after the checkout brought the customer here. --}}
<div class="modal fade" id="order_successfully" aria-labelledby="order_successfully_title" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content lk-thanks">
            <button class="lk-window__shut lk-thanks__shut" type="button" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            <x-lk.scene name="parcel_pack" :height="150" early />
            <h2 class="lk-window__title" id="order_successfully_title">{{translate('Thank_you_for_your_purchase!')}}</h2>
            <p>{{ translate('the_shop_has_your_order_and_gets_it_ready') }}</p>
            <p class="lk-thanks__numbers">
                <span>{{ $isPlural ? translate('your_order_numbers') : translate('your_order_number') }}</span>
                @foreach ($orderSuccessIds as $orderSuccessId)<bdi>{{ $orderSuccessId }}</bdi>@endforeach
            </p>
            <div class="lk-thanks__do">
                <x-lk.button kind="main" wide icon="route" :href="route('track-order.order-wise-result-view', ['order_id' => last($orderSuccessIds)])">{{ translate('track_order') }}</x-lk.button>
                <x-lk.button kind="text" :href="route('home')">{{ translate('Explore_More_Items') }}</x-lk.button>
            </div>
        </div>
    </div>
</div>
