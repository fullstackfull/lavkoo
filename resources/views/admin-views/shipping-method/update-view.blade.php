@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontResolver')
@extends('layouts.admin.app')

@section('title', translate('change_a_way_of_sending'))

@section('content')
    @php
        $market = $method['storefront_country'] ?: StorefrontResolver::fromConfig()->defaultCountry();
        $isMarketTold = StorefrontChoice::isTold(country: $market);
        $asItsCustomersPay = fn (Closure $figure): mixed => $newMarkets->asItsCustomersPay(storefront: $method['storefront_country'], callback: $figure);
    @endphp
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('change_a_way_of_sending')" :back="route('admin.business-settings.shipping-method.index')" :backLabel="translate('shipping_methods')" />

        <form action="{{route('admin.business-settings.shipping-method.update',[$method['id']])}}" class="k-pane k-sheet k-one-way" method="post">
            @csrf
            <header class="k-one-way__of">
                @if ($isMarketTold)<x-k.flag :market="$market" :size="46" />@endif
                <div>
                    <h2 dir="auto">{{ $method['title'] }}</h2>
                    @if ($isMarketTold)<p>{{ translate('customers_in_this_market_choose_it') }}: <b>{{ StorefrontChoice::nameOf(country: $market) }}</b></p>@endif
                </div>
                @if ($method['status'] != 1)<x-k.badge>{{ translate('switched_off') }}</x-k.badge>@endif
            </header>
            @component('admin-views.shipping-method.partials._on-the-road')
                @slot('door')
                    <x-k.field :label="translate('Title')" for="title" :error="$errors->first('title')" required>
                        <input type="text" name="title" id="title" value="{{ old('title', $method['title']) }}" class="form-control" dir="auto" maxlength="200" placeholder="{{translate('title')}}" required>
                    </x-k.field>
                @endslot
                @slot('road')
                    <x-k.field :label="translate('Shipping_Duration')" for="duration" :hint="translate('Ex') . ': ' . translate('4_to_6_days')" :error="$errors->first('duration')" required>
                        <input type="text" name="duration" id="duration" value="{{ old('duration', $method['duration']) }}" class="form-control" dir="auto" required>
                    </x-k.field>
                @endslot
                @slot('sign')
                    <x-k.field :label="translate('Shipping_Cost')" for="cost" :hint="translate('zero_means_the_customer_pays_nothing_for_it')" :error="$errors->first('cost')" required>
                        <span class="k-unit">
                            <input type="number" step="{{ $asItsCustomersPay(static fn (): string => smallestUnitOfTheDefaultCurrency()) }}" min="0" max="1000000" name="cost" id="cost"
                                   value="{{ $asItsCustomersPay(static fn (): float|int => usdToDefaultCurrency(amount: $method['cost'])) }}"
                                   class="form-control" required>
                            <span class="k-unit__of">{{ $asItsCustomersPay(static fn (): string => getCurrencySymbol(type: 'default')) }}</span>
                        </span>
                    </x-k.field>
                @endslot
            @endcomponent
            <x-k.in-other-languages :of="$method" :fields="['title' => translate('Title'), 'duration' => translate('Shipping_Duration')]" :most="100" />
            @include('admin-views.shipping-method.partials._carried-by')
            <x-k.word>{{ translate('a_new_price_counts_from_the_next_order_orders_that_stand_keep_theirs') }}</x-k.word>
            <x-k.save>
                <x-k.button type="reset">{{ translate('reset') }}</x-k.button>
                <x-k.button type="submit" variant="primary">{{ translate('save_Changes') }}</x-k.button>
            </x-k.save>
        </form>
    </div>
@endsection
