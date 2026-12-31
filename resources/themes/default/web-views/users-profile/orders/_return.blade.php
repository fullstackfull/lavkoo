{{-- One request for a piece to go back: where it stands, the parcel, what the shop said, and what was asked. Expects $refund and $told (App\Services\Refund\ReturnsOfACustomer). --}}
@use('App\Services\Refund\ExchangeOfAReturn')
@php
    $wantsAnother = $told['wanted'] === ExchangeOfAReturn::ANOTHER_ONE;
    $asked = ['name' => translate('you_asked_for_it'), 'state' => 'done', 'when' => dateForItsReaders(date: $refund->created_at, format: 'j F')];
    $saidYes = ['name' => translate('the_shop_said_yes'), 'state' => 'done', 'icon' => 'store'];
    $last = $wantsAnother && ($refund->status !== 'refunded' || $told['exchange_order_id'])
        ? ['name' => translate('another_one_is_sent_to_you'), 'icon' => 'repeat']
        : ['name' => translate('the_money_is_back'), 'icon' => 'coins'];
    $parcel = $told['return_shipment'];
@endphp
<div class="lk-return">
    @if ($refund->status == 'pending')
        <x-lk.road :stations="[$asked, ['name' => translate('the_shop_looks_at_it'), 'state' => 'now', 'icon' => 'store'], $last + ['state' => 'ahead']]" />
        <p class="lk-return__said">{{ translate('the_shop_looks_at_your_request_and_answers_you_here') }}</p>
    @elseif($refund->status == 'approved')
        <x-lk.road :stations="[$asked, $saidYes, $last + ['state' => 'now']]" />
        <p class="lk-return__said">{{ $wantsAnother ? translate('the_shop_said_yes_and_sends_you_another_one') : translate('the_shop_said_yes_and_the_money_is_on_its_way_to_you') }}</p>
    @elseif($refund->status == 'refunded')
        <x-lk.road :stations="[$asked, $saidYes, $last + ['state' => 'done']]" />
        @if ($told['exchange_order_id'])
            <p class="lk-return__said"><a href="{{ $isAGuest ?? false ? route('track-order.index', ['order_id' => $told['exchange_order_id']]) : route('account-order-details', ['id' => $told['exchange_order_id']]) }}">{{ translate('another_one_was_sent_with_order') }} <bdi>#{{ $told['exchange_order_id'] }}</bdi></a></p>
        @else
            <p class="lk-return__said">{{ translate('the_money_came_back_to_you') }}</p>
        @endif
    @elseif($refund->status == 'rejected')
        <x-lk.road :stations="[$asked, ['name' => translate('the_shop_said_no'), 'state' => 'lost', 'icon' => 'close-circle']]" />
        <p class="lk-return__said">{{ $told['why_it_was_refused'] ? translate('the_shop_did_not_accept_it') : translate('the_shop_did_not_accept_it_write_to_the_shop_to_learn_why') }}</p>
    @endif

    @if ($refund->status === 'rejected' && $told['why_it_was_refused'])
        <figure class="lk-return__why">
            <figcaption>{{ translate('what_the_shop_answered') }}</figcaption>
            <blockquote dir="auto">{{ $told['why_it_was_refused'] }}</blockquote>
        </figure>
    @elseif ($told['instructions'])
        <figure class="lk-return__why">
            <figcaption>{{ translate('what_the_shop_asks_of_you') }}</figcaption>
            <blockquote dir="auto">{{ $told['instructions'] }}</blockquote>
        </figure>
    @endif
    @includeWhen($told['second_look'] && !($isAGuest ?? false), 'web-views.users-profile.orders._second-look', ['look' => $told['second_look']])
    @if ($parcel)
        <section class="lk-return__parcel" aria-label="{{ translate('the_parcel_you_send_back') }}">
            <x-lk.icon name="truck" size="26" />
            <div>
                <b>{{ $parcel['step'] }}</b>
                @if ($parcel['received_at'])<time datetime="{{ $parcel['received_at'] }}">{{ dateForItsReaders(date: $parcel['received_at'], format: 'j F Y') }}</time>@endif
                <dl>
                    <div><dt>{{ translate('number_of_the_return') }}</dt><dd><bdi dir="ltr">{{ $parcel['reference'] }}</bdi></dd></div>
                    @if ($parcel['carrier'])<div><dt>{{ translate('who_carries_it') }}</dt><dd><bdi>{{ $parcel['carrier'] }}</bdi></dd></div>@endif
                    @if ($parcel['tracking_number'])<div><dt>{{ translate('tracking_number') }}</dt><dd><bdi dir="ltr">{{ $parcel['tracking_number'] }}</bdi></dd></div>@endif
                </dl>
            </div>
        </section>
    @endif

    @include('web-views.users-profile.orders._piece', ['detail' => $order_details])
    @if ($refund->quantity && $refund->quantity < $order_details->qty)<p class="lk-return__many">{{ translate('pieces_you_send_back') }}: <bdi>{{ $refund->quantity }} / {{ $order_details->qty }}</bdi></p>@endif
    @unless ($wantsAnother && ($refund->status !== 'refunded' || $told['exchange_order_id']))
        @include('web-views.users-profile.orders._back', ['isBack' => $refund->status == 'refunded', 'givesBack' => $refund->quantity && $refund->quantity < $order_details->qty ? $refund->amount : null])
    @endunless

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
