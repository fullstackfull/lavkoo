@extends('layouts.admin.app')

@section('title', translate('warehouses'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('warehouses')" :subtitle="translate('where_the_stock_stands_and_moving_it_changes_nothing_for_sale')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="offcanvas" data-bs-target="#new-warehouse" aria-controls="new-warehouse"><x-k.icon name="plus" :size="16" />{{ translate('add_warehouse') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.marketplace.partials.supply._follows', ['off' => 'a_sale_takes_from_no_warehouse_what_stands_here_is_what_somebody_placed'])

        <section class="k-pane k-night k-stage k-street" aria-label="{{ translate('all_warehouses') }}">
            @if ($warehouses->isEmpty())
                <x-k.empty scene="shelf" :title="translate('no_warehouses_yet')" :text="translate('add_the_first_one_and_say_what_stands_in_it')" />
            @else
                <ol>
                    @foreach ($warehouses as $warehouse)
                        @include('admin-views.marketplace.partials.supply._house')
                    @endforeach
                </ol>
                <p class="k-street__key">
                    <svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true" class="k-house__box"><rect width="20" height="20" rx="2.5" /><path d="M10 0v7M0 7.5h20" /></svg>
                    {{ translate('one_box_stands_for_this_many_units') }}: <b class="k-num">{{ number_format($street['per_box']) }}</b>
                </p>
            @endif
        </section>

        <section class="k-spot">
            <form method="get" class="k-spot__ask">
                <label for="spot-product">{{ translate('where_does_this_product_stand') }}</label>
                @include('admin-views.marketplace.partials.supply._find', ['id' => 'spot-product', 'value' => $productId, 'known' => $goods, 'goes' => true])
                <button class="k-btn k-btn--secondary">{{ translate('look_up') }}</button>
            </form>

            @if ($product)
                @include('admin-views.marketplace.partials.supply._where-it-stands')
            @elseif ($productId)
                <x-k.empty scene="search_none" :title="translate('product_not_found')" :text="translate('write_its_name_or_its_number')" />
            @elseif ($waiting !== [])
                <h2 class="k-title">{{ translate('these_stand_in_no_warehouse_yet') }}</h2>
                <ul class="k-spot__waiting">
                    @foreach ($waiting as $one)
                        <li><a href="{{ route('admin.marketplace.warehouses.index', ['product_id' => $one['id']]) }}">
                            <img src="{{ $one['picture'] }}" alt="" loading="lazy" width="64" height="76">
                            <span><b><bdi>{{ $one['name'] }}</bdi></b><small>@if ($one['market'])<bdi>{{ $one['market'] }}</bdi>@endif<span>{{ translate('without_a_place') }}: <b class="k-num">{{ number_format($one['left']) }}</b></span></small></span>
                        </a></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="new-warehouse" aria-labelledby="new-warehouse-title" @if (session()->hasOldInput('name')) data-k-sent-back @endif>
        <div class="offcanvas-header">
            <h2 class="offcanvas-title" id="new-warehouse-title">{{ translate('add_warehouse') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
        </div>
        <form class="offcanvas-body k-newone" action="{{ route('admin.marketplace.warehouses.store') }}" method="post">
            @csrf
            <x-k.field :label="translate('name')" for="warehouse-name" required :error="$errors->first('name')">
                <input type="text" name="name" id="warehouse-name" class="form-control" required maxlength="191" value="{{ old('name') }}">
            </x-k.field>
            <x-k.field :label="translate('short_name')" for="warehouse-code" :hint="translate('a_few_letters_to_find_it_by')" :error="$errors->first('code')">
                <input type="text" name="code" id="warehouse-code" class="form-control k-short" maxlength="40" value="{{ old('code') }}" dir="ltr">
            </x-k.field>
            @if ($countries !== [])
                <x-k.field :label="translate('country')" for="warehouse-country" :error="$errors->first('country') ?: $errors->first('city_id')">
                    <select name="country" id="warehouse-country" class="form-control">
                        <option value="">{{ translate('choose') }}</option>
                        @foreach ($countries as $country)<option value="{{ $country['name_en'] }}" @selected(old('country') === $country['name_en'])>{{ $country['name'] }}</option>@endforeach
                    </select>
                </x-k.field>
                @include('partials.address._unified-address-fields', ['ui' => 'bs5', 'idPrefix' => 'warehouse-place', 'countrySelector' => '#warehouse-country', 'placeOnly' => true, 'address' => ['country' => old('country'), 'region_id' => old('region_id'), 'city_id' => old('city_id'), 'geo_place_id' => old('place_id')]])
            @endif
            <x-k.field :label="translate('address')" for="warehouse-address" :error="$errors->first('address')">
                <input type="text" name="address" id="warehouse-address" class="form-control" maxlength="512" value="{{ old('address') }}">
            </x-k.field>
            <x-k.field :label="translate('whose_warehouse_it_is')" for="warehouse-seller" :error="$errors->first('seller_id')">
                <select name="seller_id" id="warehouse-seller" class="form-control">
                    <option value="">{{ translate('in_house') }}</option>
                    @foreach ($shops as $sellerId => $shop)<option value="{{ $sellerId }}" @selected((int) old('seller_id') === $sellerId)>{{ $shop }}</option>@endforeach
                </select>
            </x-k.field>
            <label class="k-yesno" for="warehouse-default"><span><b>{{ translate('default_warehouse') }}</b><small>{{ translate('only_one_warehouse_is_the_default_the_last_one_chosen') }}</small></span><input type="checkbox" name="is_default" value="1" class="k-switch" id="warehouse-default" @checked(old('is_default'))></label>
            <button class="k-btn k-btn--primary">{{ translate('add_warehouse') }}</button>
        </form>
    </div>
@endsection

@if ($countries !== [])
    @push('script')
        @include('partials.address._unified-address-script')
    @endpush
@endif
