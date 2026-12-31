@php
    use App\Models\Seller;
    use App\Services\Marketplace\WorkLeftOfASeller;
    $__seller = auth('seller')->user();
    $__hasWorkLeft = WorkLeftOfASeller::mayBeFinished() && $__seller instanceof Seller && app(WorkLeftOfASeller::class)->isLeftTo($__seller);
@endphp
<x-k.entry :title="translate('this_shop_has_no_outside_sellers_now')" :heading="translate('this_shop_has_no_outside_sellers_now')" :lead="translate($__hasWorkLeft ? 'you_can_still_finish_your_open_orders_your_refunds_and_take_out_your_money' : 'the_orders_and_the_money_of_a_seller_stay_with_the_administration_which_will_answer_your_questions')" :line="getWebConfig(name: 'company_name')">
    @if ($__hasWorkLeft)
        <a class="k-entry__button" href="{{ route('vendor.orders.list', ['all']) }}">{{ translate('to_your_orders') }}</a>
    @else
        <a class="k-entry__button" href="{{ route('home') }}">{{ translate('back_to_the_shop') }}</a>
    @endif
</x-k.entry>
