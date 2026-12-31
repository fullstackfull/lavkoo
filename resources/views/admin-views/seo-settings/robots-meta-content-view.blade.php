@extends('layouts.admin.app')

@php
    $isForAll = $pageName == 'default';
    $name = $isForAll ? translate('for_every_page_that_has_no_words_of_its_own') : translate($pageData['page_title'] ?? 'page');
    $picture = $pageData?->meta_image_full_url['path'] ?? '';
@endphp

@section('title', $name)

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$name" :subtitle="translate('choose_what_search_engines_may_show_of_this_page_and_the_title_text_and_picture_it_is_shared_with')" :back="route('admin.seo-settings.robots-meta-content.index')" :backLabel="translate('pages_of_the_shop')" />
        @include('admin-views.seo-settings._inline-menu')

        <form action="{{ route('admin.seo-settings.robots-meta-content.page-content-update') }}" method="POST" enctype="multipart/form-data" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            @if($pageName == 'default')
                <input type="hidden" name="page_name" value="{{ 'default' }}">
            @else
                <input type="hidden" name="page_name" value="{{ $pageData['page_name'] ?? ''}}">
            @endif
            <x-k.bench style="--k-side: 42%">
                <div class="k-pane k-sheet" data-k-lengths data-k-short="{{ translate('a_little_short') }}" data-k-fits="{{ translate('it_fits') }}" data-k-long="{{ translate('longer_than_is_taken') }}">
                    <x-k.part :title="translate('its_words')">
                        <x-k.field :label="translate('title_in_the_search')" for="meta_title" required :hint="$suggestedTitle ? translate('a_title_you_could_use_for_the_home_page') . ': ' . $suggestedTitle : null">
                            <input type="text" class="form-control" id="meta_title" placeholder="{{ $suggestedTitle }}" value="{{ old('meta_title', $pageData['meta_title'] ?? '') }}" data-required-msg="{{ translate('meta_title_is_required') }}" name="meta_title" maxlength="60" dir="auto" required>
                            <span class="k-length" data-k-length="meta_title" data-k-least="30" data-k-most="60"></span>
                        </x-k.field>
                        <x-k.field :label="translate('description_in_the_search')" for="meta_description" required>
                            <textarea class="form-control" rows="4" id="meta_description" name="meta_description" maxlength="160" dir="auto" data-required-msg="{{ translate('meta_description_required') }}" required>{{ old('meta_description', $pageData['meta_description'] ?? '') }}</textarea>
                            <span class="k-length" data-k-length="meta_description" data-k-least="70" data-k-most="160"></span>
                        </x-k.field>
                    </x-k.part>
                    <x-k.part :title="translate('the_picture_of_a_shared_link')">
                        <div class="k-shared-picture">
                            <x-k.drop shape="2/1" :src="$picture" for="meta_image">
                                <input type="file" data-picture="page_sharing" name="meta_image" id="meta_image" class="upload-file__input single_file_input" data-max-size="{{ getFileUploadMaxSize() }}" data-k-name="{{ translate('the_picture_of_a_shared_link') }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" value="{{ $pageData?->meta_image_full_url['path'] ?? '' }}">
                            </x-k.drop>
                            <x-media-guide for="page_sharing" />
                        </div>
                    </x-k.part>
                    <x-k.part :title="translate('its_place_in_the_search')">
                        <x-k.field :label="translate('the_one_address_it_is_found_under')" for="canonicals_url" :hint="translate('the_address_search_engines_list_this_page_under_leave_it_empty_to_use_the_pages_own')">
                            <input type="url" class="form-control" id="canonicals_url" name="canonicals_url" dir="ltr" value="{{ $pageData['canonicals_url'] ?? '' }}">
                        </x-k.field>
                        @include('admin-views.product.partials._seo-section', ['seo' => $pageData])
                    </x-k.part>
                    <x-k.save>
                        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                        <button type="{{ config('app.mode') == 'demo' ? 'button' : 'submit' }}" class="k-btn k-btn--primary {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('save') }}</button>
                    </x-k.save>
                </div>
                <x-slot:side>
                    <section class="k-pane k-search-sheet k-search-sheet--one">
                        <p class="k-search-sheet__asked"><x-k.icon name="search" :size="18" /><span>{{ translate('somebody_searches_for') }} <b dir="auto">{{ $isForAll ? getWebConfig(name: 'company_name') : $name }}</b></span></p>
                        <div data-k-when="meta_index=index" @if ($pageData?->index === 'noindex') hidden @endif>
                            @include('admin-views.seo-settings.partials._in-search', [
                                'title' => $isForAll ? getWebConfig(name: 'company_name') : $name,
                                'text' => translate('your_description_will_stand_here'),
                                'address' => ($pageData['page_url'] ?? null) ?: url('/'),
                                'mirrors' => ['title' => 'meta_title', 'text' => 'meta_description'],
                            ])
                        </div>
                        <p class="k-search-sheet__hidden" data-k-when="meta_index=noindex" @if ($pageData?->index !== 'noindex') hidden @endif><x-k.icon name="eye-off" :size="20" /> {{ translate('it_is_hidden_from_the_search') }}</p>
                    </section>
                    <section class="k-pane k-shared">
                        <h2>{{ translate('when_its_link_is_shared') }}</h2>
                        <figure>
                            <img src="{{ $picture }}" data-k-mirror-picture="meta_image" alt="" @if (!$picture) hidden @endif>
                            <figcaption><bdi dir="ltr">{{ parse_url(url('/'), PHP_URL_HOST) }}</bdi><b data-k-mirror="meta_title" data-k-empty="{{ $name }}" dir="auto"></b><span data-k-mirror="meta_description" dir="auto"></span></figcaption>
                        </figure>
                    </section>
                </x-slot:side>
            </x-k.bench>
        </form>
    </div>
@endsection
