@use('App\Services\Seo\WhatCanBeFound')
@extends('layouts.admin.app')

@section('title', translate('words_of_one_page_for_the_search'))

@php
    $languageNames = collect(webConfigList(name: 'language'))->pluck('name', 'code');
    $nameOfLanguage = static fn (?string $code): string => $code === null ? translate('without_a_language') : languageNameForItsReaders(code: $code, name: $languageNames[$code] ?? Locale::getDisplayLanguage(getLanguageCode(country_code: $code), 'en'));
    $kindNames = ['product' => translate('product'), 'category' => translate('category'), 'brand' => translate('brand'), 'vendor' => translate('vendor'), 'page' => translate('page')];
    $layers = [
        'translation' => translate('written_here'),
        'base' => translate('from_the_page_itself'),
        'template' => translate('from_a_pattern'),
        'none' => translate('nobody_has_written_it'),
    ];
@endphp

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('words_of_one_page_for_the_search')" :subtitle="translate('its_title_and_its_description_in_each_language')" />
        @include('admin-views.seo-settings._inline-menu')

        <section class="k-pane k-which">
            <form action="{{ route('admin.seo-settings.translations.index') }}" method="get" class="k-which__ask">
                <x-k.field :label="translate('which_kind_of_page')" for="entity_type">
                    <x-k.choose for="entity_type" look="words" :label="translate('which_kind_of_page')">
                        @foreach ($entityTypes as $kind)<x-k.choice :value="$kind">{{ $kindNames[$kind] }}</x-k.choice>@endforeach
                    </x-k.choose>
                    <select name="entity_type" id="entity_type" class="form-select">
                        @foreach ($entityTypes as $kind)
                            <option value="{{ $kind }}" @selected($entityType === $kind)>{{ $kindNames[$kind] }}</option>
                        @endforeach
                    </select>
                </x-k.field>
                <x-k.field :label="translate('part_of_its_name')" for="words">
                    <input type="search" name="words" id="words" class="form-control" value="{{ $words }}" dir="auto">
                </x-k.field>
                <x-k.field :label="translate('or_its_number')" for="entity_id">
                    <input type="number" name="entity_id" id="entity_id" class="form-control" min="1" value="{{ $words === '' ? $entityId : '' }}">
                </x-k.field>
                <x-k.field :label="translate('Language')" for="k-language">
                    <select name="language" id="k-language" class="form-select">
                        @foreach ($languages as $lang)
                            <option value="{{ $lang }}" @selected($language === $lang)>{{ $nameOfLanguage($lang) }}</option>
                        @endforeach
                    </select>
                </x-k.field>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('show') }}</button>
            </form>
            @if (!$entityId)
                @if ($called->isNotEmpty())
                    <p class="k-which__lead">{{ $words === '' ? translate('added_last') : translate('found') }}</p>
                    <ul class="k-which__found">
                        @foreach ($called as $id => $name)
                            <li><a href="{{ route('admin.seo-settings.translations.index', ['entity_type' => $entityType ?? 'product', 'entity_id' => $id, 'language' => $language]) }}" dir="auto">{{ $name }}</a></li>
                        @endforeach
                    </ul>
                @else
                    <p class="k-which__lead">{{ translate('nothing_is_called_that') }}</p>
                @endif
            @endif
        </section>

        @if ($entityType && $entityId)
            @php $isRtl = \App\Services\Localization\LanguageOfAFolder::isWrittenFromRightToLeft($language); @endphp
            <form action="{{ route('admin.seo-settings.translations.save') }}" method="post">
                @csrf
                <input type="hidden" name="entity_type" value="{{ $entityType }}">
                <input type="hidden" name="entity_id" value="{{ $entityId }}">
                <input type="hidden" name="language_code" value="{{ $language }}">
                <x-k.bench style="--k-side: 42%">
                    <div class="k-pane k-sheet" data-k-lengths data-k-short="{{ translate('a_little_short') }}" data-k-fits="{{ translate('it_fits') }}" data-k-long="{{ translate('its_end_is_cut_off') }}">
                        <x-k.part :title="$entityName ?? $kindNames[$entityType] . ' ' . $entityId" :lead="$kindNames[$entityType] . '، ' . $nameOfLanguage($language)">
                            <x-k.field :label="translate('title_in_the_search')" for="title">
                                <input type="text" name="title" id="title" class="form-control" maxlength="191" @if ($isRtl) dir="rtl" @endif value="{{ old('title', $existing->title ?? '') }}">
                                <span class="k-length" data-k-length="title" data-k-least="30" data-k-most="60"></span>
                            </x-k.field>
                            <x-k.field :label="translate('description_in_the_search')" for="description">
                                <textarea name="description" id="description" rows="3" maxlength="1000" class="form-control" @if ($isRtl) dir="rtl" @endif>{{ old('description', $existing->description ?? '') }}</textarea>
                                <span class="k-length" data-k-length="description" data-k-least="70" data-k-most="160"></span>
                            </x-k.field>
                            <x-k.field :label="translate('words_people_search_for')" for="keywords">
                                <input type="text" name="keywords" id="keywords" class="form-control" maxlength="500" value="{{ old('keywords', $existing->keywords ?? '') }}" dir="auto">
                            </x-k.field>
                        </x-k.part>
                        <x-k.part :title="translate('when_its_link_is_shared')" :lead="translate('what_is_left_empty_is_taken_from_the_title_and_the_description')">
                            <x-k.field :label="translate('title_of_the_shared_link')" for="og_title">
                                <input type="text" name="og_title" id="og_title" class="form-control" maxlength="191" @if ($isRtl) dir="rtl" @endif value="{{ old('og_title', $existing->og_title ?? '') }}">
                            </x-k.field>
                            <x-k.field :label="translate('text_of_the_shared_link')" for="og_description">
                                <textarea name="og_description" id="og_description" rows="2" maxlength="1000" class="form-control" @if ($isRtl) dir="rtl" @endif>{{ old('og_description', $existing->og_description ?? '') }}</textarea>
                            </x-k.field>
                            <x-k.field :label="translate('address_of_the_picture')" for="og_image">
                                <input type="text" dir="ltr" name="og_image" id="og_image" class="form-control" maxlength="2048" value="{{ old('og_image', $existing->og_image ?? '') }}">
                            </x-k.field>
                        </x-k.part>
                        <x-k.part :title="translate('what_search_engines_may_do')">
                            {{-- A box that is not ticked is absent from what is sent, so each switch has its "no" beside it. --}}
                            <x-k.line kind="switch" for="idx" :label="translate('they_may_show_the_page')">
                                <input type="hidden" name="is_indexable" value="0">
                                <label class="switcher"><input type="checkbox" name="is_indexable" value="1" class="switcher_input" id="idx" @checked(old('is_indexable', $existing->is_indexable ?? true))><span class="switcher_control"></span></label>
                            </x-k.line>
                            <x-k.line kind="switch" for="fol" :label="translate('they_may_follow_its_links')">
                                <input type="hidden" name="is_followable" value="0">
                                <label class="switcher"><input type="checkbox" name="is_followable" value="1" class="switcher_input" id="fol" @checked(old('is_followable', $existing->is_followable ?? true))><span class="switcher_control"></span></label>
                            </x-k.line>
                            <x-k.field :label="translate('the_one_address_it_is_found_under')" for="canonical_url" :hint="translate('the_address_search_engines_list_this_page_under_leave_it_empty_to_use_the_pages_own')">
                                <input type="text" dir="ltr" name="canonical_url" id="canonical_url" class="form-control" maxlength="2048" value="{{ old('canonical_url', $existing->canonical_url ?? '') }}">
                            </x-k.field>
                        </x-k.part>
                        <x-k.save>
                            <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
                        </x-k.save>
                    </div>
                    <x-slot:side>
                        @if ($resolved)
                            <section class="k-pane k-search-sheet k-search-sheet--one">
                                <p class="k-search-sheet__asked"><x-k.icon name="search" :size="18" /><span>{{ translate('somebody_searches_for') }} <b dir="auto">{{ $entityName }}</b></span></p>
                                @include('admin-views.seo-settings.partials._in-search', [
                                    'title' => $resolved['title'] ?: ($entityName ?? translate('it_has_no_title_yet')),
                                    'text' => $resolved['description'] ?: translate('it_has_no_description'),
                                    'mirrors' => ['title' => 'title', 'text' => 'description'],
                                ])
                                <x-k.facts lines :items="[
                                    [translate('where_the_title_comes_from'), $layers[$resolved['source']['title'] ?? 'none']],
                                    [translate('where_the_description_comes_from'), $layers[$resolved['source']['description'] ?? 'none']],
                                ]" />
                            </section>
                        @endif
                        <p class="k-told"><x-k.icon name="info" :size="20" /><span>{{ translate('the_page_of_a_product_shows_the_words_written_in_the_product_itself_what_is_written_here_is_kept_but_the_shop_does_not_show_it_yet') }}</span></p>
                    </x-slot:side>
                </x-k.bench>
            </form>
        @endif

        <section class="k-pane k-search-sheet k-kept-words">
            <h2>{{ translate('written_last') }}</h2>
            @if ($recent->isNotEmpty())
                <ol class="k-search-sheet__list">
                    @foreach ($recent as $row)
                        @php
                            $kind = WhatCanBeFound::kindOf(seoableType: $row->seoable_type);
                            $name = WhatCanBeFound::nameOf(kind: $kind, id: $row->seoable_id);
                        @endphp
                        <li>
                            @include('admin-views.seo-settings.partials._in-search', ['title' => $row->title ?: ($name ?? translate('it_has_no_title_yet')), 'text' => $row->description])
                            <div class="k-search-sheet__mend">
                                <p><b><bdi>{{ $name ?? translate('it_is_no_longer_there') }}</bdi></b><span>{{ $kindNames[$kind] ?? '' }}</span><span>{{ $nameOfLanguage($row->language_code) }}</span></p>
                                @if ($kind && $name)
                                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.seo-settings.translations.index', ['entity_type' => $kind, 'entity_id' => $row->seoable_id, 'language' => $row->language_code]) }}">{{ translate('edit') }}</a>
                                @endif
                                <a data-by-post href="{{ route('admin.seo-settings.translations.delete', ['id' => $row->id]) }}" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" aria-label="{{ translate('delete') }}" title="{{ translate('delete') }}" data-k-surely="{{ $name ?? translate('it_is_no_longer_there') }}"><x-k.icon name="trash" :size="16" /></a>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @else
                <x-k.empty scene="card" :title="translate('no_seo_entries_yet')" :text="translate('choose_an_entity_and_language_to_edit_its_seo')" />
            @endif
        </section>
    </div>
    @include('admin-views.seo-settings.partials._surely', ['title' => translate('delete_these_words'), 'lead' => translate('the_words_of_the_shop_itself_take_their_place')])
@endsection
