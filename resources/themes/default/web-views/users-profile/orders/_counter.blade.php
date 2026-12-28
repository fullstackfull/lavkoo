{{-- An order made in the shop itself has no road: it was handed over there, or still lies there. --}}
<section class="lk-stage lk-counter" data-lk-scheme="dark">
    <div>
        <p class="lk-where__small">{{ translate('bought_inside_the_shop') }}</p>
        <h2 class="lk-where__now">{{ translate($order['order_status'] === 'delivered' ? 'you_took_it_with_you_from_the_shop' : 'your_order_lies_in_the_shop') }}</h2>
    </div>
    <x-lk.scene name="bag_full" :height="150" />
</section>
