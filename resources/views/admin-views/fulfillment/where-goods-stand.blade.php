@php
    $states = ['available', 'held', 'arriving', 'returned', 'damaged', 'expired', 'stopped'];
    $whose = static fn (string $of): string => $of === '' ? translate('goods_of_the_shop') : $of;
@endphp
@extends('layouts.admin.app')

@section('title', translate('where_goods_stand'))

@section('content')
    <x-k.area name="supply" script />
    <x-k.area name="depot" />
    <div class="content container-fluid k-depot">
        <x-k.page-header :title="translate('where_goods_stand')" :subtitle="translate('each_unit_is_counted_in_one_place_and_one_state')" :back="route('admin.fulfillment-providers.index')" />
        @if ($errors->any())<p class="k-field__error" role="alert">{{ $errors->first() }}</p>@endif

        <form method="GET" action="{{ route('admin.fulfillment-providers.where-goods-stand') }}" class="k-row">
            <input class="form-control" name="sku" maxlength="190" dir="ltr" value="{{ $asked }}" placeholder="{{ translate('sku_in_our_shop') }}" aria-label="{{ translate('sku_in_our_shop') }}">
            <input class="form-control" name="variant" maxlength="190" dir="ltr" value="{{ $variant }}" placeholder="{{ translate('variant') }}" aria-label="{{ translate('variant') }}">
            <button class="k-btn k-btn--secondary" type="submit">{{ translate('show') }}</button>
        </form>

        @if ($asked !== '')
            <x-k.pane class="k-night k-stage" :title="$product->name ?? $asked" :note="$product === null ? translate('no_single_product_of_the_shop_has_this_sku') : translate('an_image_of_a_place_is_shown_and_never_added')">
                @if ($called->count() > 1)
                    <nav class="k-row" aria-label="{{ translate('products') }}">
                        @foreach ($called as $one)
                            <a class="k-btn k-btn--{{ $one->is($product) ? 'primary' : 'secondary' }}" href="{{ route('admin.fulfillment-providers.where-goods-stand', ['sku' => $asked, 'variant' => $variant, 'product' => $one->id]) }}" @if ($one->is($product)) aria-current="true" @endif><bdi>{{ $one->name }}</bdi> {{ app(\App\Services\Catalog\ProductCodeScope::class)->countryTag(product: $one) }} <span dir="ltr">#{{ $one->id }}</span></a>
                        @endforeach
                    </nav>
                @endif
                @if ($places->isNotEmpty())
                    <div class="k-table-wrap">
                        <table class="k-table k-table--folds">
                            <thead><tr><th>{{ translate('place') }}</th>@foreach ($states as $state)<th class="k-table__num">{{ translate('goods_state_' . $state) }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($places as $goods)
                                    <tr>
                                        <td class="k-cell--grows"><b><bdi>{{ $goods->place->name }}</bdi></b> @if ($goods->isAnImage())<x-k.badge>{{ translate('image_of_another_place') }}</x-k.badge>@endif @if ($goods->isOld)<x-k.badge tone="warning">{{ translate('its_count_is_old') }}</x-k.badge>@endif
                                            <p class="k-note"><bdi>{{ $whose($goods->goodsOf()) }}</bdi></p>@if ($goods->readAt)<p class="k-note">{{ dateForItsReaders($goods->readAt, 'j M, h:i A') }}</p>@endif</td>
                                        @foreach ($states as $state)<td class="k-table__num"><span class="k-num">{{ $goods->$state === null ? '—' : number_format($goods->$state) }}</span></td>@endforeach
                                    </tr>
                                @endforeach
                                @foreach ($together as $of => $sums)
                                    <tr><td class="k-cell--grows"><b>{{ translate('total') }}</b> <bdi>{{ $whose($of) }}</bdi></td>@foreach ($states as $state)<td class="k-table__num"><b class="k-num">{{ number_format($sums[$state]) }}</b></td>@endforeach</tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @elseif ($product !== null)
                    <x-k.empty scene="rings" :title="translate('no_place_knows_a_count_of_it')" />
                @endif
            </x-k.pane>
        @endif

        <x-k.pane :title="translate('how_far_a_count_is_trusted')" :note="translate('a_place_without_a_rule_is_as_it_was')">
            <div class="k-table-wrap">
                <table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('place') }}</th><th>{{ translate('its_rule') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($locations as $location)
                            @php $rule = $rules->get($location->id); @endphp
                            <tr>
                                <td class="k-cell--grows"><b><bdi>{{ $location->name }}</bdi></b> <bdi class="k-note" dir="ltr">{{ $location->code }}</bdi></td>
                                <td>
                                    @if ($rule === null)—@endif
                                    @if ($rule?->image_of_location_id)<p>{{ translate('image_of_another_place') }}: <bdi>{{ $locations->firstWhere('id', $rule->image_of_location_id)?->name }}</bdi></p>@endif
                                    @if ($rule && $rule->goods_of !== '')<p>{{ translate('whose_goods_they_are') }}: <bdi>{{ $rule->goods_of }}</bdi></p>@endif
                                    @if ($rule?->trusted_hours)<p>{{ translate('hours_a_count_is_trusted') }}: <span class="k-num">{{ $rule->trusted_hours }}</span></p>@endif
                                    @if ($rule?->shortest_life_days !== null)<p>{{ translate('shortest_life_in_days') }}: <span class="k-num">{{ $rule->shortest_life_days }}</span></p>@endif
                                    @if ($rule?->stops_when_old)<x-k.badge tone="warning">{{ translate('an_old_count_stops_the_sale') }}</x-k.badge>@endif
                                </td>
                                <td class="k-table__num"><button class="k-btn k-btn--secondary k-btn--sm" type="button" data-bs-toggle="modal" data-bs-target="#k-rule-{{ $location->id }}">{{ translate('change') }}</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-k.pane>

        @foreach ($locations as $location)
            @php $rule = $rules->get($location->id); @endphp
            <x-k.dialog id="k-rule-{{ $location->id }}" :title="translate('its_rule')" :of="$location->name">
                <form method="POST" action="{{ route('admin.fulfillment-providers.where-goods-stand.save', $location->id) }}">@csrf
                    <div class="modal-body k-fields">
                        <x-k.field :label="translate('image_of_another_place')" for="k-image-{{ $location->id }}" :hint="translate('the_same_shelf_seen_in_another_system')">
                            <select class="form-select" id="k-image-{{ $location->id }}" name="image_of_location_id"><option value="">—</option>@foreach ($locations->where('id', '!=', $location->id) as $other)<option value="{{ $other->id }}" @selected($rule?->image_of_location_id === $other->id)>{{ $other->name }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('whose_goods_they_are')" for="k-of-{{ $location->id }}" :hint="translate('empty_where_they_are_the_shops')"><input class="form-control" id="k-of-{{ $location->id }}" name="goods_of" maxlength="60" value="{{ $rule?->goods_of }}"></x-k.field>
                        <x-k.field :label="translate('hours_a_count_is_trusted')" for="k-hours-{{ $location->id }}"><input class="form-control" type="number" min="1" max="8760" id="k-hours-{{ $location->id }}" name="trusted_hours" value="{{ $rule?->trusted_hours }}"></x-k.field>
                        <x-k.field :label="translate('shortest_life_in_days')" for="k-life-{{ $location->id }}" :hint="translate('units_without_a_day_are_not_judged')"><input class="form-control" type="number" min="0" max="3650" id="k-life-{{ $location->id }}" name="shortest_life_days" value="{{ $rule?->shortest_life_days }}"></x-k.field>
                        <label class="form-check is-whole"><input class="form-check-input" type="checkbox" name="stops_when_old" value="1" @checked($rule?->stops_when_old)> {{ translate('an_old_count_stops_the_sale') }}</label>
                    </div>
                    <div class="modal-footer"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></div>
                </form>
            </x-k.dialog>
        @endforeach
    </div>
@endsection
