@php
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;

    $mayBook = app(LogisticsRights::class)->may(right: LogisticsRight::Book, country: MarketOfAnAccount::of($standing));
    $at = [$standing->account->provider, $standing->account->id];
@endphp
@extends('layouts.admin.app')

@section('title', $standing->name())

@section('content')
    <div class="content container-fluid k-by-hand">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'booked'])

        <x-k.pane :title="translate('follow_a_parcel_booked_there')" :note="translate('its_number_is_asked_for_there_first_and_no_second_parcel_is_booked')">
            @foreach ($locks as $lock)<p class="k-held"><x-k.icon name="alert" :size="18" /><span>{{ $lock }}</span></p>@endforeach
            <form method="GET" action="{{ route('admin.fulfillment-providers.who-ships.booked', $at) }}" class="k-booked__order">
                <x-k.field :label="translate('order_number')" for="k-order" :error="$errors->first('order')" required><input class="form-control" type="number" inputmode="numeric" min="1" id="k-order" name="order" value="{{ $asked }}" required></x-k.field>
                <x-k.button :variant="$order ? 'secondary' : 'primary'" type="submit">{{ translate('show_its_goods') }}</x-k.button>
            </form>
            @if ($asked !== null && $order === null)
                <p class="k-note">{{ translate('this_shop_has_no_order_with_this_number') }}</p>
            @elseif ($order !== null && $left->isEmpty())
                <p class="k-note">{{ translate('everything_in_this_order_has_a_parcel_already') }}</p>
            @elseif ($order !== null && $mayBook && $followable !== [])
                <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.booked.follow', $at) }}" class="k-sheet k-booked__goods">@csrf
                    <input type="hidden" name="order" value="{{ $order->id }}">
                    <div class="k-fields">
                        <x-k.field :label="translate('its_number_there')" for="k-number" :error="$errors->first('number')" required><input class="form-control" id="k-number" name="number" maxlength="120" dir="ltr" value="{{ old('number') }}" required></x-k.field>
                        @if (count($followable) === 1)<input type="hidden" name="service" value="{{ $followable[0] }}">
                        @else<x-k.field :label="translate('which_service')" for="k-service" :error="$errors->first('service')" required><select class="form-select" id="k-service" name="service">@foreach ($followable as $one)<option value="{{ $one }}" @selected(old('service') === $one)>{{ translate('entrusted_service_' . $one) }}</option>@endforeach</select></x-k.field>@endif
                    </div>
                    <h3 class="k-title">{{ translate('what_is_in_the_parcel') }}</h3>
                    @error('units')<p class="k-held"><x-k.icon name="alert" :size="18" /><span>{{ $message }}</span></p>@enderror
                    <div class="k-fields">@foreach ($left as $line)<x-k.field :label="$line->title" :for="'k-line-' . $line->id"><input class="form-control" type="number" min="0" max="{{ $line->left }}" id="k-line-{{ $line->id }}" name="units[{{ $line->id }}]" value="{{ old('units.' . $line->id, $line->left) }}"></x-k.field>@endforeach</div>
                    <x-k.step-up id="k-follow-step-up" action="stock_release" :words="false" />
                    <x-k.button variant="primary" type="submit">{{ translate('follow_it') }}</x-k.button>
                </form>
            @endif
        </x-k.pane>

        @if ($withoutCode->isNotEmpty())
            <x-k.pane :title="translate('orders_whose_code_is_missing')" :note="translate('flextock_shows_the_code_on_its_page_and_wants_it_for_a_label_or_a_return')">
                <ul class="k-dearer">
                    @foreach ($withoutCode as $parcel)
                        <li>
                            <div><a class="k-link" href="{{ route('admin.fulfillment-providers.fulfillments.show', $parcel->provider_fulfillment_id) }}">{{ translate('order') }} <span dir="ltr">#{{ $parcel->fulfillment->order_id }}</span></a><small><bdi dir="ltr">{{ $parcel->our_number }}</bdi></small></div>
                            @if ($mayBook)<form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.booked.code', [...$at, $parcel->provider_fulfillment_id]) }}" class="k-booked__code">@csrf<x-k.field :label="translate('its_code_there')" :for="'k-code-' . $parcel->id" required><input class="form-control" id="k-code-{{ $parcel->id }}" name="code" maxlength="60" dir="ltr" placeholder="FTT-" required></x-k.field><x-k.button size="sm" type="submit">{{ translate('check_and_keep_it') }}</x-k.button></form>@endif
                        </li>
                    @endforeach
                </ul>
            </x-k.pane>
        @endif
    </div>
@endsection
