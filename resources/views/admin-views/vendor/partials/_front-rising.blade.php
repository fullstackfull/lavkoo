{{-- The front of a shop that is being built: the name goes up on the sign, the cover fills the window, the logo hangs in the door, the owner stands in front of it. What is not there yet is only drawn in chalk. --}}
<div class="k-rising">
    <div class="k-front is-open" data-k-cloth="1">
        <span class="k-front__sign" dir="auto"><span data-k-mirror="shop_name"></span><span class="k-rising__chalk">{{ translate('name_of_the_shop_goes_here') }}</span></span>
        <span class="k-front__cloth" aria-hidden="true"></span>
        <span class="k-front__house">
            <span class="k-front__window" aria-hidden="true"><img data-k-mirror-picture="banner" alt="" hidden><i></i></span>
            <span class="k-front__door" aria-hidden="true"><img data-k-mirror-picture="logo" alt="" hidden><x-k.icon name="store" :size="26" /></span>
        </span>
    </div>
    <div class="k-rising__owner">
        <span class="k-rising__face" aria-hidden="true"><img data-k-mirror-picture="image" alt="" hidden><x-k.icon name="user" :size="22" /></span>
        <p><small>{{ translate('owner') }}</small><b dir="auto"><span data-k-mirror="f_name"></span> <span data-k-mirror="l_name"></span></b></p>
        <p class="k-rising__place"><small>{{ translate('address') }}</small><b dir="auto" data-k-mirror="shop_address"></b></p>
    </div>
    <p class="k-rising__state" role="status"><span class="is-not-yet">{{ translate('it_opens_when_nothing_is_missing') }}</span><span class="is-ready">{{ translate('ready_to_open') }}</span></p>
</div>
