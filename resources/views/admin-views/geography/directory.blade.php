@extends('layouts.admin.app')

@section('title', translate('directory_of_places'))

@section('content')
    @php
        $levelNames = array_column($form?->levels ?? [], 'names', 'code');
        $here = static fn (array $with = []): string => route('admin.geography.directory.index', array_filter(['country' => $country] + $with, static fn ($value): bool => $value !== null && $value !== ''));
        $nameOfCountry = array_column($countries, 'name', 'code')[$country] ?? '';
        $nearOnes = array_filter($countries, static fn (array $one): bool => in_array($one['code'], $near, true));
    @endphp
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('directory_of_places')" :subtitle="translate('directory_of_places_subtitle')" />
        @include('admin-views.geography.partials._way', ['active' => 'directory'])

        @if ($country === null)
            <x-k.empty scene="pin" :title="translate('the_directory_is_empty')" :text="translate('the_directory_is_empty_help')">
                <x-slot:action><x-k.button variant="primary" icon="download" :href="route('admin.geography.import.index')">{{ translate('bring_places_in') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @else
            <form method="GET" action="{{ route('admin.geography.directory.index') }}" class="k-world__find" role="search">
                <x-k.field :label="translate('country')" for="world-country">
                    <select class="form-select" id="world-country" name="country" data-k-goes>
                        @if ($nearOnes !== [])<optgroup label="{{ translate('countries_you_sell_in') }}">@foreach ($nearOnes as $one)<option value="{{ $one['code'] }}" @selected($one['code'] === $country)>{{ $one['name'] }}</option>@endforeach</optgroup>@endif
                        <optgroup label="{{ translate('all_countries') }}">@foreach ($countries as $one)@unless (in_array($one['code'], $near, true))<option value="{{ $one['code'] }}" @selected($one['code'] === $country)>{{ $one['name'] }}</option>@endunless @endforeach</optgroup>
                    </select>
                </x-k.field>
                <x-k.field :label="$under ? translate('search_under') . ' ' . $under->name : translate('search_by_any_name')" for="world-words">
                    <input class="form-control" id="world-words" type="search" name="q" value="{{ $words }}" maxlength="100" autocomplete="off" dir="auto">
                </x-k.field>
                @if ($under)<input type="hidden" name="under" value="{{ $under->id }}">@endif
                <x-k.button type="submit" icon="search">{{ translate('search') }}</x-k.button>
            </form>

            <ol class="k-world__road" aria-label="{{ translate('where_you_are') }}">
                <li><a href="{{ $here() }}" @if (!$under && $words === '') aria-current="true" @endif><x-k.flag :market="$country" :size="22" /><b>{{ $nameOfCountry }}</b></a></li>
                @if ($under)
                    @foreach (array_slice($under->path, 1) as $step)
                        <li><a href="{{ $here(['under' => $step['id']]) }}"><b dir="auto">{{ $step['name'] }}</b><small>@include('admin-views.geography.partials._level', ['code' => $step['level'], 'names' => $levelNames[$step['level']] ?? null])</small></a></li>
                    @endforeach
                    <li><a href="{{ $here(['under' => $under->id]) }}" aria-current="true"><b dir="auto">{{ $under->name }}</b><small>@include('admin-views.geography.partials._level', ['code' => $under->level, 'names' => $levelNames[$under->level] ?? null])</small></a></li>
                @endif
            </ol>

            <div class="k-world">
                <section aria-label="{{ translate('places') }}">
                    @if ($page->places === [])
                        <x-k.empty icon="pin" :title="$words !== '' ? translate('no_place_of_this_name') : translate('nothing_lies_under_this_place_yet')" :text="$words !== '' ? translate('no_place_of_this_name_help') : translate('nothing_lies_under_this_place_yet_help')" />
                    @else
                        <ul class="k-world__list">
                            @foreach ($page->places as $place)
                                @php($other = $place->name !== $place->names[''] ? $place->names[''] : ($place->names['en'] ?? null))
                                <li>
                                    <a class="k-world__name" href="{{ $place->hasChildren ? $here(['under' => $place->id]) : route('admin.geography.directory.place', $place->id) }}"><b dir="auto">{{ $place->name }}</b>@if ($other && $other !== $place->name)<small dir="auto">{{ $other }}</small>@endif</a>
                                    <span class="k-world__level">@include('admin-views.geography.partials._level', ['code' => $place->level, 'names' => $levelNames[$place->level] ?? null])@if ($words !== '' && count($place->path) > 1)<small dir="auto">{{ implode(' / ', array_column(array_slice($place->path, 1), 'name')) }}</small>@endif</span>
                                    <span class="k-world__mark">@if (!$place->isSelectable && \App\Enums\Geography\PlaceLevel::from($place->level)->isLivedIn())<x-k.badge>{{ translate('not_offered_to_customers') }}</x-k.badge>@endif</span>
                                    <a class="k-round" href="{{ route('admin.geography.directory.place', $place->id) }}" data-k-tip="{{ translate('open_the_place') }}" aria-label="{{ translate('open_the_place') }}: {{ $place->name }}"><x-k.icon name="edit" :size="16" /></a>
                                </li>
                            @endforeach
                        </ul>
                        @if ($page->next || request()->filled('after'))
                            <nav class="k-world__pages" aria-label="{{ translate('pages') }}">
                                @if (request()->filled('after'))<x-k.button variant="ghost" :href="$here(['under' => $under?->id, 'q' => $words])">{{ translate('back_to_the_first') }}</x-k.button>@endif
                                @if ($page->next)<x-k.button :href="$here(['under' => $under?->id, 'q' => $words, 'after' => $page->next])">{{ translate('show_the_next') }}</x-k.button>@endif
                            </nav>
                        @endif
                    @endif
                </section>

                <aside>
                    @if ($under)
                        <h2 class="k-title" dir="auto">{{ $under->name }}</h2>
                        <x-k.facts lines :items="collect($under->names)->except('')->map(static fn (string $name, string $language): array => [strtoupper($language), $name])->take(6)->values()->all()" />
                        <p><x-k.button icon="edit" :href="route('admin.geography.directory.place', $under->id)">{{ translate('open_the_place') }}</x-k.button></p>
                    @endif
                    @if ($mayEdit)
                        <details class="k-world__deed" @if ($errors->any()) open @endif>
                            <summary><x-k.icon name="plus" :size="17" />{{ $under ? translate('add_a_place_here') : translate('add_a_region') }}</summary>
                            <form method="POST" action="{{ route('admin.geography.directory.add') }}">@csrf
                                <input type="hidden" name="country" value="{{ $country }}"><input type="hidden" name="under" value="{{ $under?->id ?? array_column($countries, 'place_id', 'code')[$country] }}">
                                <x-k.field :label="translate('name')" for="add-name" name="name" required :error="$errors->first('name') ?: null" :hint="translate('the_name_people_there_use')"><input class="form-control" id="add-name" name="name" value="{{ old('name') }}" maxlength="200" required dir="auto"></x-k.field>
                                <x-k.field :label="translate('address_name_ar')" for="add-ar" name="name_ar"><input class="form-control" id="add-ar" name="name_ar" value="{{ old('name_ar') }}" maxlength="200" dir="auto"></x-k.field>
                                <x-k.field :label="translate('address_name_en')" for="add-en" name="name_en"><input class="form-control" id="add-en" name="name_en" value="{{ old('name_en') }}" maxlength="200" dir="auto"></x-k.field>
                                <x-k.field :label="translate('level_of_a_place')" for="add-level" name="level" required :error="$errors->first('level') ?: null">
                                    <select class="form-select" id="add-level" name="level" required>@foreach (array_diff(\App\Enums\Geography\PlaceLevel::codes(), ['country']) as $code)<option value="{{ $code }}" @selected(old('level', $under ? 'locality' : 'admin1') === $code)>@include('admin-views.geography.partials._level', ['code' => $code, 'names' => $levelNames[$code] ?? null])</option>@endforeach</select>
                                </x-k.field>
                                <x-k.button type="submit" variant="primary">{{ translate('add_the_place') }}</x-k.button>
                            </form>
                        </details>
                    @endif
                    <p class="k-note">{{ translate('a_place_opens_no_market') }}</p>
                    @if ($page->release)<p class="k-note">{{ translate('release') }}: <bdi class="k-num">{{ $page->release }}</bdi> <a href="{{ route('admin.geography.import.country', $country) }}">{{ translate('what_is_here_of_the_country') }}</a></p>@endif
                </aside>
            </div>
        @endif
    </div>
@endsection
