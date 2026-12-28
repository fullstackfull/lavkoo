@extends('layouts.admin.app')

@use('App\Services\Address\AddressCatalogEditor')

@section('title', $city->exists ? translate('address_edit_city') : translate('address_add_city'))

@section('content')
    @php
        $latitude = old('latitude', $city->latitude);
        $longitude = old('longitude', $city->longitude);
    @endphp
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$city->exists ? translate('address_edit_city') : translate('address_add_city')" :subtitle="translate('address_city_form_help')" :back="route('admin.address-system.cities.index')" :back-label="translate('cities_of_the_addresses')" />
        @include('admin-views.address.partials._tabs', ['active' => 'cities'])

        <x-k.bench>
            <form method="POST" action="{{ $city->exists ? route('admin.address-system.cities.update', $city->id) : route('admin.address-system.cities.store') }}">@csrf
                <x-k.part :title="translate('address_city')">
                    <div class="k-askings">
                        <x-k.field :label="translate('address_name_ar')" for="city-name-ar" name="name_ar" required :error="$errors->first('name_ar') ?: null">
                            <input class="form-control" id="city-name-ar" name="name_ar" value="{{ old('name_ar', $city->name_ar) }}" maxlength="191" required dir="auto">
                        </x-k.field>
                        <x-k.field :label="translate('address_name_en')" for="city-name-en" name="name_en" required :error="$errors->first('name_en') ?: null">
                            <input class="form-control" id="city-name-en" name="name_en" dir="ltr" value="{{ old('name_en', $city->name_en) }}" maxlength="191" required>
                        </x-k.field>
                        <x-k.field class="is-whole" :label="translate('address_region')" for="city-region" name="region_id" required :error="$errors->first('region_id') ?: null" :hint="$city->exists ? translate('address_city_moved_note') : null">
                            <select class="form-select" id="city-region" name="region_id" required data-k-tells="[data-k-region-name]">
                                <option value="">{{ translate('address_choose_region') }}</option>
                                @foreach ($regions as $region)
                                    <option value="{{ $region->id }}" @selected((int) old('region_id', $city->region_id) === $region->id)>{{ $region->name_ar }} / {{ $region->name_en }}@if (! $region->is_active) ({{ translate('inactive') }})@endif</option>
                                @endforeach
                            </select>
                        </x-k.field>
                    </div>
                </x-k.part>
                <x-k.part :title="translate('where_the_city_lies')">
                    <div class="k-askings">
                        <x-k.field :label="translate('address_latitude')" for="city-latitude" name="latitude" :error="$errors->first('latitude') ?: null">
                            <input class="form-control" id="city-latitude" name="latitude" dir="ltr" inputmode="decimal" value="{{ $latitude }}">
                        </x-k.field>
                        <x-k.field :label="translate('address_longitude')" for="city-longitude" name="longitude" :error="$errors->first('longitude') ?: null">
                            <input class="form-control" id="city-longitude" name="longitude" dir="ltr" inputmode="decimal" value="{{ $longitude }}">
                        </x-k.field>
                        <x-k.field class="is-whole" :label="translate('address_rank')" for="city-rank" name="sort_order" :error="$errors->first('sort_order') ?: null" :hint="translate('address_rank_help')">
                            <input class="form-control" id="city-rank" name="sort_order" dir="ltr" type="number" min="0" step="1" value="{{ old('sort_order', $city->sort_order ?? 0) }}">
                        </x-k.field>
                    </div>
                </x-k.part>
                <x-k.save :making="! $city->exists"><x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button></x-k.save>
            </form>

            <x-slot:side>
                <x-k.look :title="translate('the_city_on_an_address')">
                    <div class="k-envelope">
                        <svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="55" /><circle cx="60" cy="60" r="34" /><path d="M60 1v118M1 60h118" /><g data-k-needle @if (! is_numeric($latitude) || ! is_numeric($longitude)) hidden @endif style="--k-east: {{ is_numeric($longitude) ? max(-1, min(1, ($longitude - 45) / 13)) : 0 }}; --k-north: {{ is_numeric($latitude) ? max(-1, min(1, ($latitude - 24) / 9)) : 0 }}"><circle cx="60" cy="60" r="6" /></g></svg>
                        <p><b data-k-mirror="name_ar" data-k-empty="{{ translate('address_name_ar') }}" dir="auto">{{ old('name_ar', $city->name_ar) }}</b><b data-k-mirror="name_en" data-k-empty="{{ translate('address_name_en') }}" dir="auto">{{ old('name_en', $city->name_en) }}</b><span data-k-region-name dir="auto">{{ $city->region ? $city->region->name_ar . ' / ' . $city->region->name_en : '' }}</span></p>
                    </div>
                </x-k.look>
                @if ($city->exists)
                    <div class="k-citymarks">
                        <x-k.facts lines>
                            <div><dt>{{ translate('status') }}</dt><dd><x-k.badge :tone="$city->is_active ? 'success' : 'neutral'">{{ $city->is_active ? translate('active') : translate('inactive') }}</x-k.badge></dd></div>
                            @if ($city->source)<div><dt>{{ translate('source') }}</dt><dd @if ($city->source !== AddressCatalogEditor::ADMIN_SOURCE) dir="ltr" @endif>{{ $city->source === AddressCatalogEditor::ADMIN_SOURCE ? translate('address_source_admin') : $city->source }}</dd></div>@endif
                            @if ($city->source_updated_at)<div><dt>{{ translate('address_source_date') }}</dt><dd>{{ dateForItsReaders(date: $city->source_updated_at, format: 'j F Y') }}</dd></div>@endif
                            <div><dt>{{ translate('number_of_the_city') }}</dt><dd class="k-num">{{ $city->id }}</dd></div>
                        </x-k.facts>
                        <form method="POST" action="{{ route('admin.address-system.cities.status', $city->id) }}"
                              @if ($city->is_active) onsubmit="return confirm(@js(translate('address_switch_off_confirm')))" @endif>@csrf
                            <input type="hidden" name="active" value="{{ $city->is_active ? 0 : 1 }}">
                            <x-k.button type="submit" size="sm" :icon="$city->is_active ? 'pause' : 'play'">{{ $city->is_active ? translate('address_switch_off') : translate('address_switch_on') }}</x-k.button>
                        </form>
                    </div>
                @endif
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection
