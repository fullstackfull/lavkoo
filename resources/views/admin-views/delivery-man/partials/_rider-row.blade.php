{{-- One rider of the list. Expects `deliveryMen`, `carried`: how many orders by how long they are out, `held`: the cash they have on them, and `showsMoney`. --}}
@php
    use App\Services\Delivery\RidersOnTheRoad;

    $name = trim($deliveryMen['f_name'] . ' ' . $deliveryMen['l_name']);
    $phone = $deliveryMen['country_code'] . $deliveryMen['phone'];
    $average = $deliveryMen->rating[0]->average ?? null;
    $asks = session('direction') === 'rtl' ? '؟' : '?';
    $stretchNames = ['today' => translate('today'), 'yesterday' => translate('yesterday'), 'week' => translate('days_ago_within_a_week'), 'longer' => translate('longer_than_a_week')];
    $underway = array_sum($carried);
    $file = $showsMoney ? route('admin.delivery-man.earning-statement-overview', ['id' => $deliveryMen['id']]) : route('admin.delivery-man.order-history-log', ['id' => $deliveryMen['id']]);
@endphp
<tr @class(['is-stopped' => $deliveryMen->is_active != 1])>
    <td class="k-cell--grows">
        <div class="k-riders__who">
            <span @class(['k-riders__face', 'is-on' => $deliveryMen->is_online == 1 && $deliveryMen->is_active == 1])>
                <x-k.avatar :name="$name" :src="$deliveryMen['image'] ? getStorageImages(path: $deliveryMen->image_full_url, type: 'backend-profile') : null" />
            </span>
            <span>
                <a class="k-table__key" dir="auto" title="{{ $name }}" href="{{ $file }}">{{ $name }}</a>
                <span class="k-table__under">
                    @if ($phone)<a dir="ltr" href="tel:{{ $phone }}">{{ $phone }}</a>@endif
                    <a class="k-riders__mail" href="mailto:{{ $deliveryMen['email'] }}" data-k-tip="{{ $deliveryMen['email'] }}" aria-label="{{ $deliveryMen['email'] }}"><x-k.icon name="mail" :size="15" /></a>
                </span>
            </span>
        </div>
    </td>
    <td class="k-cell--road" data-k-name="{{ translate('orders_with_them_now') }}">
        <div @class(['k-out', 'is-empty' => !$underway])>
            @foreach (RidersOnTheRoad::STRETCHES as $stretch => $most)
                @php $count = $carried[$stretch] ?? 0; @endphp
                <span class="is-{{ $stretch }}" @if ($count) data-k-tip="{{ translate('left_the_shop') }} {{ $stretchNames[$stretch] }}: {{ $count }}" @endif>
                    @if ($count)<i aria-hidden="true">@for ($dot = 0; $dot < min($count, 12); $dot++)<i></i>@endfor</i><b class="k-num">{{ $count }}</b>@endif
                </span>
            @endforeach
        </div>
        <span class="k-table__under">
            <a @class(['is-none' => !$deliveryMen->orders_count]) href="{{ route('admin.orders.list', ['all', 'delivery_man_id' => $deliveryMen['id']]) }}">{{ translate('all_their_orders') }}: <span class="k-num">{{ $deliveryMen->orders_count }}</span></a>
        </span>
    </td>
    @if ($showsMoney)
        <td class="k-table__num k-cell--cash" data-k-name="{{ translate('cash_in_hand') }}">
            @foreach ($held['cash'] ?? [] as $sum)<b class="k-num">{{ $sum }}</b>@endforeach
            @if (!empty($held['cash']))
                <span class="k-table__under">{{ !empty($held['since']) ? translate('last_handed_over_on') . ' ' . dateForItsReaders($held['since'], 'j M') : translate('handed_nothing_over_yet') }}</span>
            @else
                <span class="k-riders__nothing">{{ translate('no_cash') }}</span>
            @endif
        </td>
    @endif
    <td class="k-cell--stars" data-k-name="{{ translate('rating') }}">
        <a @if ($showsMoney) href="{{ route('admin.delivery-man.rating', ['id' => $deliveryMen['id']]) }}" @endif @class(['is-none' => $average === null])>
            @if ($average === null){{ translate('not_rated_yet') }}@else<x-k.icon name="star" :size="15" /><b class="k-num">{{ number_format($average, 1, '.', ' ') }}</b>@endif
        </a>
    </td>
    <td class="k-cell--switch">
        <form action="{{route('admin.delivery-man.status-update')}}" method="post" id="deliveryman_status{{ $deliveryMen['id'] }}-form" class="no-reload-form">
            @csrf
            <input type="hidden" name="id" value="{{ $deliveryMen['id'] }}">
            <label class="switcher" for="deliveryman_status{{ $deliveryMen['id'] }}">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="deliveryman_status{{ $deliveryMen['id'] }}"
                       {{ $deliveryMen->is_active == 1 ? 'checked' : '' }} aria-label="{{ translate('may_work') }}: {{ $name }}"
                       data-modal-type="input-change-form"
                       data-modal-form="#deliveryman_status{{ $deliveryMen['id'] }}-form"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/deliveryman-status-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/deliveryman-status-off.png') }}"
                       data-on-title="{{ translate('let_this_rider_work_again') . ' ' . $name . $asks }}"
                       data-off-title="{{ translate('stop_this_rider') . ' ' . $name . $asks }}"
                       data-on-message="<p>{{ translate('if_enabled_this_deliveryman_can_log_in_to_the_system_and_deliver_products') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_this_deliveryman_cannot_log_in_to_the_system_and_deliver_any_products') }}</p>@if ($underway)<p>{{ translate('orders_with_them_now') }}: {{ $underway }}</p>@endif"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
        </form>
    </td>
    <td class="k-cell--do">
        <div class="k-table__actions">
            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('their_file') }}" aria-label="{{ translate('their_file') }}" href="{{ $file }}"><x-k.icon name="eye" :size="16" /></a>
            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon edit" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{ route('admin.delivery-man.edit', [$deliveryMen['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
            <a href="javascript:" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete delete-data" data-id="delivery-man-{{ $deliveryMen['id'] }}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></a>
        </div>
        <form action="{{route('admin.delivery-man.delete',[$deliveryMen['id']])}}" method="post" id="delivery-man-{{ $deliveryMen['id'] }}">
            @csrf @method('delete')
        </form>
    </td>
</tr>
