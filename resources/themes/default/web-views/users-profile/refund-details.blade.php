{{-- How far a return came. The page of the order asks for it and shows it in its window; opened by its own address it stands in refund-details-page. --}}
@php($refundDetailsSummery = \App\Utils\OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $order_details['id']))
@php($asked = ['name' => translate('you_asked_for_it'), 'state' => 'done', 'when' => dateForItsReaders(date: $refund->created_at, format: 'j F')])
<div class="lk-return">
    @if ($refund->status == 'pending')
        <x-lk.road :stations="[$asked, ['name' => translate('the_shop_looks_at_it'), 'state' => 'now', 'icon' => 'store'], ['name' => translate('the_money_is_back'), 'state' => 'ahead', 'icon' => 'coins']]" />
        <p class="lk-return__said">{{ translate('the_shop_looks_at_your_request_and_answers_you_here') }}</p>
    @elseif($refund->status == 'approved')
        <x-lk.road :stations="[$asked, ['name' => translate('the_shop_said_yes'), 'state' => 'done', 'icon' => 'store'], ['name' => translate('the_money_is_back'), 'state' => 'now', 'icon' => 'coins']]" />
        <p class="lk-return__said">{{ translate('the_shop_said_yes_and_the_money_is_on_its_way_to_you') }}</p>
    @elseif($refund->status == 'refunded')
        <x-lk.road :stations="[$asked, ['name' => translate('the_shop_said_yes'), 'state' => 'done', 'icon' => 'store'], ['name' => translate('the_money_is_back'), 'state' => 'done', 'icon' => 'coins']]" />
        <p class="lk-return__said">{{ translate('the_money_came_back_to_you') }}</p>
    @elseif($refund->status == 'rejected')
        <x-lk.road :stations="[$asked, ['name' => translate('the_shop_said_no'), 'state' => 'lost', 'icon' => 'close-circle']]" />
        <p class="lk-return__said">{{ translate('the_shop_did_not_accept_it_write_to_the_shop_to_learn_why') }}</p>
    @endif

    @include('web-views.users-profile.orders._piece', ['detail' => $order_details])
    @include('web-views.users-profile.orders._back', ['isBack' => $refund->status == 'refunded'])

    <figure class="lk-return__why">
        <figcaption>{{ translate('what_you_wrote') }}</figcaption>
        <blockquote dir="auto">{{$refund->refund_reason}}</blockquote>
    </figure>
    @if ($refund->images !=null)
        <div class="lk-return__shown">
            @foreach ($refund->images_full_url as $key => $photo)
                <a data-lightbox="mygallery" href="{{$photo['path']}}" aria-label="{{ translate('view') }} {{ $key + 1 }}">
                    <img src="{{ getStorageImages(path: $photo, type: 'product') }}" alt="" width="84" height="100" loading="lazy">
                </a>
            @endforeach
        </div>
    @endif
</div>
