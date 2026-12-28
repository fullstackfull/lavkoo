@extends('layouts.admin.app')

@section('title', translate('Business_Pages'))

@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Business_Pages')" :subtitle="translate('what_the_shop_says_about_itself_and_its_terms')">
            <x-slot:actions>
                <form action="{{ route('admin.pages-and-media.list') }}" method="get" class="k-search" role="search">
                    <x-k.icon name="search" :size="16" />
                    <input type="search" name="search" class="k-input" value="{{ requestString('search') }}" placeholder="{{ translate('search_by_name') }}" aria-label="{{ translate('search_by_name') }}">
                    <button type="submit" class="visually-hidden">{{ translate('search') }}</button>
                </form>
                <x-k.button variant="primary" icon="plus" :href="route('admin.pages-and-media.add')">{{ translate('Add_New_Page') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.pages-and-media._pages-and-media-inline-menu')

        <section class="k-pane k-night k-folios" aria-label="{{ translate('Business_Pages') }}">
            @if(count($businessPages) === 0)
                <x-k.empty scene="search_none" :title="translate('no_page_has_this_name')">
                    <x-slot:action><x-k.button :href="route('admin.pages-and-media.list')">{{ translate('show_all_pages') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @else
                <ul>
                    @foreach($businessPages as $key => $businessPage)
                        <li @class(['k-folio', 'is-draft' => $businessPage['status'] != 1])>
                            <a class="k-folio__paper" href="{{route('admin.pages-and-media.update', ['slug' => $businessPage['slug']]) }}" tabindex="-1" aria-hidden="true">
                                <span class="k-folio__band">@if($businessPage?->banner_full_url['path'] ?? null)<img src="{{ getStorageImages(path: $businessPage->banner_full_url, type: 'business-page') }}" alt="" loading="lazy">@endif<b dir="auto">{{ $businessPage['title'] }}</b></span>
                                <span class="k-folio__text" dir="auto">{{ Str::limit(trim(html_entity_decode(preg_replace('/<[^>]+>/', ' ', $businessPage['description'] ?? ''))), 420) ?: translate('nothing_is_written_on_it_yet') }}</span>
                            </a>
                            <div class="k-folio__said">
                                <h2 dir="auto">{{ $businessPage['title'] }}</h2>
                                <p>
                                    <x-k.badge :tone="$businessPage['status'] == 1 ? 'success' : 'neutral'">{{ $businessPage['status'] == 1 ? translate('customers_read_it') : translate('only_the_panel_sees_it') }}</x-k.badge>
                                    @if($businessPage['default_status'])<span>{{ translate('it_came_with_the_shop') }}</span>@endif
                                </p>
                                @if($businessPage['updated_at'])<p>{{ translate('last_changed') }}: <time class="k-num" datetime="{{ $businessPage['updated_at']->toDateString() }}">{{ $businessPage['updated_at']->translatedFormat('j F Y') }}</time></p>@endif
                            </div>
                            <div class="k-folio__do">
                                @if (in_array($businessPage['slug'], ['terms-and-conditions', 'about-us', 'privacy-policy']))
                                    <label class="switcher" id="default-language-status-alert"
                                           data-bs-toggle="tooltip"
                                           data-bs-title="{{ translate('this_status_button_is_not_updatable_because_this_page_was_created_by_default.') }}">
                                        <input type="checkbox" class="switcher_input" checked disabled aria-label="{{ translate('Status') }}: {{ $businessPage['title'] }}">
                                        <span class="switcher_control"></span>
                                    </label>
                                @else
                                    <form action="{{ route('admin.pages-and-media.update-status') }}"
                                          method="post" id="language-id-{{ $businessPage['id'] }}-form" class="no-reload-form reload-true">
                                        @csrf
                                        <input type="hidden" name="id" value="{{ $businessPage['id'] }}" required>
                                        <x-k.step-up :id="'page-switch-' . $businessPage['id']" action="legal_page" dialog />
                                        <label class="switcher" for="language-id-{{$businessPage['id']}}">
                                            <input
                                                class="switcher_input custom-modal-plugin"
                                                type="checkbox" value="1" name="status"
                                                id="language-id-{{$businessPage['id']}}" aria-label="{{ translate('Status') }}: {{ $businessPage['title'] }}"
                                                {{ $businessPage['status'] == 1 ? 'checked' : '' }}
                                                data-modal-type="input-change-form"
                                                data-modal-form="#language-id-{{ $businessPage['id'] }}-form"
                                                data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/self-registrations-on.png') }}"
                                                data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/self-registrations-off.png') }}"
                                                data-on-title="{{ translate('show_this_page_to_customers') }}: {{ $businessPage['title'] }}"
                                                data-off-title="{{ translate('take_this_page_away_from_customers') }}: {{ $businessPage['title'] }}"
                                                data-on-message="<p>{{ translate('its_address_opens_and_it_stands_among_the_links_of_the_shop') }}</p>"
                                                data-off-message="<p>{{ translate('its_address_leads_to_the_home_page_and_its_link_goes_what_is_written_stays') }}</p>"
                                                data-on-button-text="{{ translate('turn_on') }}"
                                                data-off-button-text="{{ translate('turn_off') }}">
                                            <span class="switcher_control"></span>
                                        </label>
                                    </form>
                                @endif
                                <span class="k-folio__tools">
                                    @if($businessPage['status'] == 1)
                                        <a class="k-round k-round--small" target="_blank" rel="noopener" href="{{ route('business-page.view', ['slug' => $businessPage['slug']]) }}" aria-label="{{ translate('open_it_in_the_shop') }}" data-k-tip="{{ translate('open_it_in_the_shop') }}"><x-k.icon name="external" :size="17" /></a>
                                    @endif
                                    <a class="k-round k-round--small" href="{{route('admin.pages-and-media.update', ['slug' => $businessPage['slug']]) }}" aria-label="{{ translate('Edit') }}: {{ $businessPage['title'] }}" data-k-tip="{{ translate('Edit') }}"><x-k.icon name="edit" :size="17" /></a>
                                    @if (!$businessPage['default_status'])
                                        <button data-bs-toggle="modal" data-bs-target="#cleanErrorLog{{ $businessPage['id'] }}" type="button" class="k-round k-round--small" aria-label="{{ translate('Delete') }}: {{ $businessPage['title'] }}" data-k-tip="{{ translate('Delete') }}"><x-k.icon name="trash" :size="17" /></button>
                                    @endif
                                </span>
                            </div>
                        </li>
                    @endforeach
                    @if (requestString('search') === '')
                        <li class="k-folio k-folio--new">
                            <a class="k-folio__paper" href="{{ route('admin.pages-and-media.add') }}"><x-k.icon name="plus" :size="26" /><b>{{ translate('a_new_sheet') }}</b><span>{{ translate('a_page_of_your_own_such_as_a_gift_guide') }}</span></a>
                        </li>
                    @endif
                </ul>
            @endif
        </section>
    </div>

    @foreach($businessPages as $key => $businessPage)
        <x-k.dialog :id="'cleanErrorLog' . $businessPage['id']" :title="translate('want_to_delete_this_page') . (Session::get('direction') === 'rtl' ? '؟' : '?')" size="narrow"
                    :lead="translate('the_page_its_text_and_its_address_are_gone_for_good_to_keep_the_text_turn_the_page_off_instead')">
            <form action="{{ config('app.mode') != 'demo' ? route('admin.pages-and-media.delete') : 'javascript:'}}" method="post">
                @csrf
                <div class="modal-body">
                <input type="hidden" name="slug" value="{{ $businessPage['slug'] }}">
                <p class="k-folio__going" dir="auto">{{ $businessPage['title'] }}</p>
                <x-k.step-up :id="'page-delete-' . $businessPage['id']" action="legal_page" />
                </div>
                <div class="modal-footer">
                    <x-k.button data-bs-dismiss="modal">{{ translate('No') }}</x-k.button>
                    <x-k.button variant="danger" type="{{ getDemoModeFormButton(type: 'button') }}" class="{{ getDemoModeFormButton(type: 'class') }}" data-bs-dismiss="modal">{{ translate('Yes_Delete') }}</x-k.button>
                </div>
            </form>
        </x-k.dialog>
    @endforeach

    @include("layouts.admin.partials.offcanvas._page-setup")
@endsection
