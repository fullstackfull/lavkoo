@use('App\Services\Seo\WordsOfAPattern')
@extends('layouts.admin.app')

@section('title', translate('patterns_for_the_words_of_the_search'))

@php
    $wordNames = WordsOfAPattern::inWords();
    $kindNames = [
        'product' => translate('product'), 'category' => translate('category'), 'brand' => translate('brand'), 'vendor' => translate('vendor'),
        'page' => translate('page'), 'blog' => translate('an_article'), 'home' => translate('the_first_page'),
    ];
    $languageNames = collect(webConfigList(name: 'language'))->pluck('name', 'code');
    $nameOfLanguage = static fn (?string $code): string => $code === null ? translate('without_a_language') : languageNameForItsReaders(code: $code, name: $languageNames[$code] ?? Locale::getDisplayLanguage(getLanguageCode(country_code: $code), 'en'));
@endphp

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('patterns_for_the_words_of_the_search')" :subtitle="translate('one_sentence_with_gaps_that_every_page_of_a_kind_fills_in_by_itself')" />
        @include('admin-views.seo-settings._inline-menu')

        <form action="{{ route('admin.seo-settings.templates.save') }}" method="post" data-k-patterns data-k-preview="{{ route('admin.seo-settings.templates.preview') }}">
            @csrf
            <x-k.bench style="--k-side: 42%">
                <div class="k-pane k-sheet" data-k-short="{{ translate('a_little_short') }}" data-k-fits="{{ translate('it_fits') }}" data-k-long="{{ translate('its_end_is_cut_off') }}">
                    <x-k.part :title="translate('a_pattern')" :lead="translate('there_is_one_for_each_kind_of_page_in_each_language_saving_it_again_replaces_it')">
                        <div class="k-two-fields">
                            <x-k.field :label="translate('for_which_pages')" for="entity_type" required>
                                <select name="entity_type" id="entity_type" class="form-select" required>
                                    @foreach ($variables as $entity => $vars)
                                        <option value="{{ $entity }}">{{ $kindNames[$entity] ?? translate($entity) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                            <x-k.field :label="translate('Language')" for="language_code" required>
                                <select name="language_code" id="language_code" class="form-select" required>
                                    @foreach ($languages as $lang)
                                        @php $code = is_array($lang) ? ($lang['code'] ?? '') : $lang; @endphp
                                        <option value="{{ $code }}">{{ $nameOfLanguage($code) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                        </div>
                        @foreach ($variables as $entity => $vars)
                            <div class="k-gaps entity-vars" data-entity="{{ $entity }}" data-k-when="entity_type={{ $entity }}" @if (!$loop->first) hidden @endif>
                                <span>{{ translate('touch_a_word_and_it_stands_where_you_write') }}</span>
                                @foreach ($vars as $variable)
                                    <button type="button" class="insert-var" data-var="{{ '{' . $variable . '}' }}">{{ $wordNames[$variable] ?? $variable }}</button>
                                @endforeach
                            </div>
                        @endforeach
                        <x-k.field :label="translate('pattern_of_the_title')" for="title_template">
                            <input type="text" name="title_template" id="title_template" class="form-control" maxlength="191" dir="auto" value="{{ old('title_template') }}">
                            <span class="k-length" id="title-advice" data-k-most="60"></span>
                        </x-k.field>
                        <x-k.field :label="translate('pattern_of_the_description')" for="description_template">
                            <textarea name="description_template" id="description_template" class="form-control" rows="3" maxlength="1000" dir="auto">{{ old('description_template') }}</textarea>
                            <span class="k-length" id="desc-advice" data-k-most="160"></span>
                        </x-k.field>
                        <x-k.line kind="switch" for="tpl_active" :label="translate('it_is_used')">
                            <label class="switcher"><input type="checkbox" name="is_active" id="tpl_active" class="switcher_input" value="1" checked><span class="switcher_control"></span></label>
                        </x-k.line>
                    </x-k.part>
                    <x-k.save making>
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
                    </x-k.save>
                </div>
                <x-slot:side>
                    <section class="k-pane k-search-sheet k-search-sheet--one">
                        <p class="k-search-sheet__asked"><x-k.icon name="search" :size="18" /><span>{{ translate('search_result_preview') }}</span></p>
                        @include('admin-views.seo-settings.partials._in-search', [
                            'title' => translate('your_title_will_stand_here'),
                            'text' => translate('your_description_will_stand_here'),
                            'ids' => ['title' => 'preview-title', 'text' => 'preview-desc'],
                        ])
                    </section>
                    <p class="k-told"><x-k.icon name="info" :size="20" /><span>{{ translate('the_shop_does_not_read_these_patterns_yet_a_product_shows_the_words_written_in_the_product_itself') }}</span></p>
                </x-slot:side>
            </x-k.bench>
        </form>

        <section class="k-pane k-kept-words">
            <h2>{{ translate('patterns_that_are_kept') }}</h2>
            @if ($templates->isNotEmpty())
                <ul class="k-patterns">
                    @foreach ($templates as $tpl)
                        <li @class(['is-off' => !$tpl->is_active])>
                            <p class="k-patterns__whose"><b>{{ $kindNames[$tpl->entity_type] ?? translate($tpl->entity_type) }}</b><span>{{ $nameOfLanguage($tpl->language_code) }}</span><span>{{ $tpl->is_active ? translate('it_is_used') : translate('it_rests') }}</span></p>
                            <div class="k-patterns__words" dir="auto">
                                @foreach (['title_template' => 'b', 'description_template' => 'p'] as $part => $tag)
                                    @if ($tpl->{$part})
                                        <{{ $tag }}>@foreach (WordsOfAPattern::partsOf(pattern: $tpl->{$part}) as $piece)@if ($piece['isFilledIn'])<mark>{{ $piece['word'] }}</mark>@else{{ $piece['word'] }}@endif @endforeach</{{ $tag }}>
                                    @endif
                                @endforeach
                            </div>
                            <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-pattern="{{ json_encode($tpl->only(['entity_type', 'language_code', 'title_template', 'description_template', 'is_active'])) }}">{{ translate('edit') }}</button>
                            <a data-by-post href="{{ route('admin.seo-settings.templates.delete', ['id' => $tpl->id]) }}" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" aria-label="{{ translate('delete') }}" title="{{ translate('delete') }}" data-k-surely="{{ ($kindNames[$tpl->entity_type] ?? translate($tpl->entity_type)) . ' (' . $nameOfLanguage($tpl->language_code) . ')' }}"><x-k.icon name="trash" :size="16" /></a>
                        </li>
                    @endforeach
                </ul>
            @else
                <x-k.empty scene="card" :title="translate('no_templates_yet')" />
            @endif
        </section>
    </div>
    @include('admin-views.seo-settings.partials._surely', ['title' => translate('delete_the_pattern'), 'lead' => translate('what_is_written_in_it_cannot_be_brought_back')])
@endsection
