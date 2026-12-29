{{-- One rider of the shop and their road of today: who they are, what they have on them now with the hour each order left, the cash of the shop they hold and what the shop owes them.
     Expects `deliveryMan` and `now`, what RidersOfAShop::each() says about them. --}}
@php
    $name = trim($deliveryMan['f_name'] . ' ' . $deliveryMan['l_name']);
    $phone = $deliveryMan['country_code'] . $deliveryMan['phone'];
    $average = $deliveryMan->rating[0]->average ?? null;
    $out = $now['parcels'];
    $shown = $out->count() > 4 ? 3 : 4;
    $stand = match (true) {
        $deliveryMan->is_active != 1 => 'stopped',
        $out->isNotEmpty() => 'road',
        $deliveryMan->is_online == 1 => 'free',
        default => 'resting',
    };
    $money = static fn (array $line, string $figure): string => riderMoney(currencyCode: $line['is_platform_money'] ? null : $line['currency_code'], amount: $line[$figure]);
    $cash = $now['account']->filter(static fn (array $line): bool => $line['cash_in_hand'] > 0);
    $owed = $now['account']->filter(static fn (array $line): bool => $line['current_balance'] > 0);
    $file = route('vendor.delivery-man.wallet.index', ['id' => $deliveryMan['id']]);
@endphp
<li class="k-lane is-{{ $stand }}">
    <div class="k-lane__who">
        <a class="k-lane__face" href="{{ $file }}" tabindex="-1" aria-hidden="true"><x-k.avatar :name="$name" :src="$deliveryMan['image'] ? getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-profile') : null" /></a>
        <div>
            <h2><a href="{{ $file }}" dir="auto">{{ $name }}</a></h2>
            <p class="k-lane__reach">
                <a dir="ltr" href="tel:{{$deliveryMan['country_code']}}{{$deliveryMan['phone']}}">{{ $phone }}</a>
                <a class="k-lane__mail" href="mailto:{{$deliveryMan['email']}}" data-k-tip="{{ $deliveryMan['email'] }}" aria-label="{{ $deliveryMan['email'] }}"><x-k.icon name="mail" :size="15" /></a>
            </p>
            <p class="k-lane__past">
                <a href="{{ route('vendor.delivery-man.rating', ['id' => $deliveryMan['id']]) }}" @class(['is-none' => $average === null])>@if ($average === null){{ translate('not_rated_yet') }}@else<x-k.icon name="star" :size="14" /><b class="k-num">{{ number_format($average, 1, '.', ' ') }}</b>@endif</a>
                <a href="{{ route('vendor.orders.list', ['all', 'delivery_man_id' => $deliveryMan['id']]) }}">{{ translate('all_their_orders') }}: <span class="k-num">{{ $deliveryMan->orders_count }}</span></a>
            </p>
        </div>
    </div>

    <div class="k-lane__way">
        <svg class="k-lane__door" viewBox="0 0 64 74" aria-hidden="true"><path class="is-wall" d="M6 74V24h52v50z"/><path class="is-awning" d="M3 12h58l3 13c0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0z"/><path class="is-door" d="M23 74V50c0-14 18-14 18 0v24z"/></svg>
        @if ($stand === 'road')
            <ol class="k-lane__load">
                @foreach ($out->take(-$shown) as $parcel)
                    <li class="is-{{ $parcel->stretch }}"><a href="{{ route('vendor.orders.details', $parcel->id) }}" aria-label="{{ translate('order_no') }} {{ $parcel->id }}">
                        <i aria-hidden="true"></i><b class="k-num">{{ $parcel->id }}</b>
                        <time datetime="{{ $parcel->left_at }}" data-k-tip="{{ translate('left_the_shop') }} {{ dateForItsReaders($parcel->left_at, 'j M, g:i A') }}">{{ dateForItsReaders($parcel->left_at, $parcel->stretch === 'today' ? 'g:i A' : 'j M') }}</time>
                    </a></li>
                @endforeach
                @if ($out->count() > $shown)<li class="k-lane__further"><a href="{{ route('vendor.orders.list', ['out_for_delivery', 'delivery_man_id' => $deliveryMan['id']]) }}"><b class="k-num">+{{ $out->count() - $shown }}</b></a></li>@endif
            </ol>
        @endif
        <svg class="k-lane__scooter" viewBox="0 0 92 70" aria-hidden="true"><use href="#k-scooter"/></svg>
        <p class="k-lane__stand">
            @if ($stand === 'road'){{ translate('orders_with_them_now') }}: <span class="k-num">{{ $out->count() }}</span>
            @else{{ match ($stand) { 'stopped' => translate('is_stopped_from_working'), 'free' => translate('ready_for_your_next_order'), default => translate('off_their_shift') } }}@endif
        </p>
    </div>

    <div class="k-lane__money">
        <section @class(['is-none' => $cash->isEmpty()])>
            @include('admin-views.delivery-man.partials._satchel', ['isFull' => $cash->isNotEmpty()])
            <h3>{{ translate('your_cash_with_them') }}</h3>
            @forelse ($cash as $line)<b class="k-num">{{ $money($line, 'cash_in_hand') }}</b>@empty<span>{{ translate('no_cash') }}</span>@endforelse
            @if ($cash->isNotEmpty())<a href="{{ route('vendor.delivery-man.wallet.cash-collect', ['id' => $deliveryMan['id']]) }}">{{ translate('collect_Cash') }}</a>@endif
        </section>
        <section @class(['is-none' => $owed->isEmpty()])>
            <svg class="k-lane__packet" viewBox="0 0 120 96" aria-hidden="true">@if ($owed->isNotEmpty())<path class="is-note" d="M20 8h80v60H20z"/><circle class="is-coin" cx="60" cy="26" r="10"/>@endif<path class="is-back" d="M8 34h104v56H8z"/><path class="is-front" d="M8 34l52 34 52-34v56H8z"/></svg>
            <h3>{{ translate('what_you_owe_them') }}</h3>
            @forelse ($owed as $line)<b class="k-num">{{ $money($line, 'current_balance') }}</b>@empty<span>{{ translate('you_owe_them_nothing') }}</span>@endforelse
            @if ($now['asks'] && app(\App\Services\Marketplace\OpenDoors::class)->named('vendor.delivery-man.withdraw.index'))<a class="is-asked" href="{{ route('vendor.delivery-man.withdraw.index', ['status' => 'pending']) }}">{{ translate('they_ask_to_be_paid') }}</a>@endif
        </section>
    </div>

    <div class="k-lane__do">
        <form action="{{route('vendor.delivery-man.update-status',[$deliveryMan['id']])}}" method="post" id="deliveryman_status{{$deliveryMan['id']}}-form" class="deliveryman_status_form">
            @csrf
            <label class="switcher" data-k-tip="{{ translate('may_work') }}">
                <input type="checkbox" class="switcher_input toggle-switch-message" id="deliveryman_status{{$deliveryMan['id']}}" name="status" value="1"
                       {{ $deliveryMan->is_active == 1 ? 'checked':'' }} aria-label="{{ translate('may_work') }}: {{ $name }}"
                       data-modal-id="toggle-status-modal"
                       data-toggle-id="deliveryman_status{{$deliveryMan['id']}}"
                       data-on-title="{{ asked(translate('let_this_rider_work_again') . ' ' . $name) }}"
                       data-off-title="{{ asked(translate('stop_this_rider') . ' ' . $name) }}"
                       data-on-message="<p>{{translate('if_enabled_this_deliveryman_can_log_in_to_the_system_and_deliver_products')}}</p>"
                       data-off-message="<p>{{translate('if_disabled_this_deliveryman_cannot_log_in_to_the_system_and_deliver_any_products')}}</p>@if ($out->isNotEmpty())<p>{{ translate('orders_with_them_now') }}: {{ $out->count() }}</p>@endif">
                <span class="switcher_control"></span>
            </label>
        </form>
        <a class="k-round k-round--small" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}: {{ $name }}" href="{{route('vendor.delivery-man.update',[$deliveryMan['id']])}}"><x-k.icon name="edit" :size="16" /></a>
        <button type="button" class="k-round k-round--small delete-data" data-id="delivery-man-{{$deliveryMan['id']}}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}: {{ $name }}"><x-k.icon name="trash" :size="16" /></button>
        <form action="{{route('vendor.delivery-man.delete',[$deliveryMan['id']])}}" method="post" id="delivery-man-{{$deliveryMan['id']}}">
            @csrf @method('delete')
        </form>
    </div>
</li>
