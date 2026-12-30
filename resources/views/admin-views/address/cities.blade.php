@extends('layouts.admin.app')

@section('title', translate('cities_of_the_addresses'))

@section('content')
    @php
        use App\Services\Localization\LanguageOfAFolder;

        $isFiltered = filled($filters['q'] ?? null) || filled($filters['region_id'] ?? null) || filled($filters['status'] ?? null);
        $isEnglish = !LanguageOfAFolder::isArabic(app()->getLocale());
        $inTheirRegions = $cities->getCollection()->groupBy('region_id');
    @endphp
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('cities_of_the_addresses')" :subtitle="translate('address_cities_subtitle')">
            <x-slot:actions>
                <x-k.button variant="primary" icon="plus" :href="route('admin.address-system.cities.create')">{{ translate('address_add_city') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.address.partials._tabs', ['active' => 'cities'])

        <form method="GET" action="{{ route('admin.address-system.cities.index') }}" class="k-gazetteer__find" role="search">
            <x-k.field :label="translate('search')" for="city-search">
                <input class="form-control" id="city-search" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" autocomplete="off">
            </x-k.field>
            <x-k.field :label="translate('address_region')" for="city-region">
                <select class="form-select" id="city-region" name="region_id">
                    <option value="">{{ translate('address_all_regions') }}</option>
                    @foreach ($regions as $region)
                        <option value="{{ $region->id }}" @selected((int) ($filters['region_id'] ?? 0) === $region->id)>{{ $isEnglish ? $region->name_en : $region->name_ar }}</option>
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('status')" for="city-status">
                <select class="form-select" id="city-status" name="status">
                    <option value="">{{ translate('address_any_status') }}</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>{{ translate('active') }}</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>{{ translate('inactive') }}</option>
                </select>
            </x-k.field>
            <x-k.button type="submit">{{ translate('filter') }}</x-k.button>
            @if ($isFiltered)<x-k.button variant="ghost" :href="route('admin.address-system.cities.index')">{{ translate('reset') }}</x-k.button>@endif
        </form>

        @if ($cities->isEmpty())
            <x-k.empty scene="pin" :title="translate('address_no_cities_found')" :text="translate('address_no_cities_match_help')" />
        @else
            {{-- The index at the back of an atlas: the region is the chapter, the city stands under it with its place on the map. --}}
            @foreach ($inTheirRegions as $ofTheRegion)
                @php $city = $ofTheRegion->first(); @endphp
                <section class="k-gazetteer">
                    <header>
                        <h2 dir="auto">{{ $isEnglish ? $city->region?->name_en : $city->region?->name_ar }}</h2>
                        @if ($city->region && ! $city->region->is_active)<x-k.badge tone="warning">{{ translate('address_region_off') }}</x-k.badge>@endif
                    </header>
                    <ul>
                        @foreach ($ofTheRegion as $city)
                            <li @class(['is-off' => !$city->is_active])>
                                <x-k.icon name="pin" :size="20" />
                                <a class="k-gazetteer__name" href="{{ route('admin.address-system.cities.edit', $city->id) }}"><b dir="auto">{{ $isEnglish ? $city->name_en : $city->name_ar }}</b>@if ($city->name_ar !== $city->name_en)<small dir="auto">{{ $isEnglish ? $city->name_ar : $city->name_en }}</small>@endif</a>
                                <span class="k-gazetteer__place">@if ($city->latitude !== null && $city->longitude !== null)<span class="k-num" dir="ltr" data-k-tip="{{ translate('address_coordinates') }}"><span class="visually-hidden">{{ translate('address_coordinates') }}: </span>{{ round($city->latitude, 4) }}, {{ round($city->longitude, 4) }}</span>@endif</span>
                                <span class="k-gazetteer__rank">@if ($city->sort_order > 0)<small>{{ translate('address_rank') }}</small><span class="k-num">{{ $city->sort_order }}</span>@endif</span>
                                <span class="k-gazetteer__from">@if ($city->source)<span class="visually-hidden">{{ translate('source') }}: </span>@include('admin-views.address.partials._source', ['source' => $city->source])@if ($city->source_updated_at)<time datetime="{{ $city->source_updated_at->toDateString() }}">{{ dateForItsReaders(date: $city->source_updated_at, format: 'j F Y') }}</time>@endif @endif</span>
                                <x-k.badge :tone="$city->is_active ? 'success' : 'neutral'">{{ $city->is_active ? translate('active') : translate('inactive') }}</x-k.badge>
                                <form method="POST" action="{{ route('admin.address-system.cities.status', $city->id) }}"
                                      @if ($city->is_active) data-k-asks="{{ translate('address_switch_off_confirm') }}" @endif>@csrf
                                    <input type="hidden" name="active" value="{{ $city->is_active ? 0 : 1 }}">
                                    <button class="k-round" type="submit" data-k-tip="{{ $city->is_active ? translate('address_switch_off') : translate('address_switch_on') }}" aria-label="{{ $city->is_active ? translate('address_switch_off') : translate('address_switch_on') }}: {{ $isEnglish ? $city->name_en : $city->name_ar }}"><x-k.icon :name="$city->is_active ? 'pause' : 'play'" :size="16" /></button>
                                </form>
                                <a class="k-round" href="{{ route('admin.address-system.cities.edit', $city->id) }}" data-k-tip="{{ translate('edit') }}" aria-label="{{ translate('edit') }}: {{ $isEnglish ? $city->name_en : $city->name_ar }}"><x-k.icon name="edit" :size="16" /></a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            @if ($cities->hasPages())
                <footer class="k-atlas__pages">{{ $cities->links() }}</footer>
            @endif
        @endif
        @if (filled($filters['q'] ?? null))
            <p class="k-toward__note"><x-k.icon name="info" :size="17" />{{ translate('address_search_limited') }}</p>
        @endif
    </div>
@endsection
