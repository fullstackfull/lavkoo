@php
    use App\Services\Localization\HowFarALanguageIs;
@endphp
@extends('layouts.admin.app')

@section('title', translate('language'))

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('languages')">
            <x-slot:actions><x-k.button variant="primary" icon="plus" data-k-make>{{ translate('Add_New_Language') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        @include('admin-views.system-setup.system-settings-inline-menu')

        <x-k.maker>@include('admin-views.system-setup.language.partials._new')</x-k.maker>

        <section class="k-pane k-night k-stage k-tongues" aria-labelledby="k-tongues-name">
            <header class="k-tongues__head">
                <h2 id="k-tongues-name">{{ translate('how_much_of_the_shop_is_read_in_each_language') }}</h2>
                <form action="{{ route('admin.system-setup.language.index') }}" method="get" class="k-search" role="search">
                    <x-k.icon name="search" :size="15" />
                    <input type="search" class="k-input" name="search" value="{{ requestString('search') }}" placeholder="{{ translate('look_for_a_language') }}" aria-label="{{ translate('look_for_a_language') }}">
                </form>
            </header>

            <ul class="k-tongues__row">
                @foreach ($languageList as $key => $language)
                    @include('admin-views.system-setup.language.partials._tongue', ['far' => HowFarALanguageIs::of(code: $language['code'])])
                @endforeach
            </ul>
            @if(count($languageList) == 0)
                <x-k.empty scene="search_none" :title="translate('no_language_found')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.system-setup.language.index') }}">{{ translate('all_languages') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <p class="k-tongues__key">
                    <span><i class="is-told"></i>{{ translate('told_in_this_language') }}</span>
                    <span><i class="is-english"></i>{{ translate('still_in_english') }}</span>
                    <span><i class="is-unmet"></i>{{ translate('no_page_with_it_was_opened_yet') }}</span>
                </p>
            @endif
        </section>

        <p class="k-aside-word"><x-k.icon name="hourglass" :size="17" />{{ translate('changing_some_settings_will_take_time_to_show_effect_please_clear_session_or_wait_for_60_minutes_else_browse_from_incognito_mode') }}</p>

        @include("admin-views.system-setup.language._language-offcanvas")
        @include('admin-views.system-setup.language.partials._questions')
    </div>

    <span id="get-language-warning-message"
          data-title="{{ translate('Warning') }}!"
          data-message="{{ translate('the_default_language_cannot_be_deleted').' !' }} {{ translate('to_delete_it_you_must_first_change_the_default_language.') }}"
          data-english="{{ translate('the_english_language_cannot_be_deleted').' !' }} {{ translate('there_are_system_dependencies_so_you_cannot_delete_it.') }}">
    </span>

    <span id="get-mark-default-warning-message"
          data-title="{{ translate('Warning') }}!"
          data-message="{{ translate('this_language_is_already_set_as_the_default_language.') }}">
    </span>

    @include("layouts.admin.partials.offcanvas._language-setup")
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/backend/admin/js/system-setup/system-setup.js') }}"></script>
@endpush
