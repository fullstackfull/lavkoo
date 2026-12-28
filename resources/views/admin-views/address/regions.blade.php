@extends('layouts.admin.app')

@section('title', translate('regions_of_the_addresses'))

@section('content')
    @php
        $sent = $regions->first(static fn ($region): bool => old('_region') === (string) $region->id);
        $most = max(1, (int) $regions->max('cities_count'));
    @endphp
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('regions_of_the_addresses')" :subtitle="translate('address_regions_subtitle')" />
        @include('admin-views.address.partials._tabs', ['active' => 'regions'])
        @include('admin-views.storefronts.markets.partials._errors')

        <div @class(['k-provinces', 'is-few' => $regions->count() < 4])>
            {{-- The arcade of the country: an arch for every region, as wide as the cities it holds, lit as far as they are switched on. --}}
            <nav class="k-arcade" data-k-street>
                @foreach ($regions as $region)
                    <a @class(['k-arcade__arch', 'is-off' => !$region->is_active, 'is-chosen' => $region->is($sent ?? $regions->first())]) href="#region-of-{{ $region->id }}" data-k-gate="{{ $region->id }}" style="--k-lit: {{ round($region->active_cities_count / max(1, $region->cities_count) * 100) }}%; --k-size: {{ round(sqrt($region->cities_count / $most), 2) }}">
                        <span aria-hidden="true"><i></i></span>
                        <b dir="auto">{{ app()->getLocale() === 'en' ? $region->name_en : $region->name_ar }}</b>
                        <small data-k-tip="{{ translate('cities_switched_on_of_all') }}">{{ translate('address_cities') }}: <span class="k-num" dir="ltr">{{ $region->active_cities_count }} / {{ $region->cities_count }}</span></small>
                    </a>
                @endforeach
            </nav>

            @foreach ($regions as $region)
                <section @class(['k-inside', 'k-region', 'is-shown' => $region->is($sent ?? $regions->first())]) id="region-of-{{ $region->id }}">
                    <header>
                        <h2 dir="auto">{{ app()->getLocale() === 'en' ? $region->name_en : $region->name_ar }}</h2>
                        <x-k.badge :tone="$region->is_active ? 'success' : 'neutral'">{{ $region->is_active ? translate('active') : translate('inactive') }}</x-k.badge>
                        <small dir="ltr">{{ $region->code }}</small>
                        <x-k.button size="sm" icon="pin" :href="route('admin.address-system.cities.index', ['region_id' => $region->id])">{{ translate('address_cities') }}</x-k.button>
                    </header>
                    <form id="region-{{ $region->id }}" method="POST" action="{{ route('admin.address-system.regions.update', $region->id) }}">@csrf
                        <input type="hidden" name="_region" value="{{ $region->id }}">
                        <x-k.field :label="translate('address_name_ar')" :for="'region-ar-' . $region->id" required>
                            <input class="form-control" id="region-ar-{{ $region->id }}" name="name_ar" value="{{ old('_region') === (string) $region->id ? old('name_ar') : $region->name_ar }}" maxlength="191" required dir="auto">
                        </x-k.field>
                        <x-k.field :label="translate('address_name_en')" :for="'region-en-' . $region->id" required>
                            <input class="form-control" id="region-en-{{ $region->id }}" dir="ltr" name="name_en" value="{{ old('_region') === (string) $region->id ? old('name_en') : $region->name_en }}" maxlength="191" required>
                        </x-k.field>
                        <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
                    </form>
                    <form class="k-region__switch" method="POST" action="{{ route('admin.address-system.regions.status', $region->id) }}"
                          @if ($region->is_active) data-k-asks="{{ translate('address_switch_off_confirm') }}" @endif>@csrf
                        <input type="hidden" name="active" value="{{ $region->is_active ? 0 : 1 }}">
                        <x-k.button type="submit" size="sm" :icon="$region->is_active ? 'pause' : 'play'">{{ $region->is_active ? translate('address_switch_off') : translate('address_switch_on') }}</x-k.button>
                        <small>{{ translate('address_region_inactive_note') }}</small>
                    </form>
                </section>
            @endforeach
        </div>
    </div>
@endsection
