@extends('layouts.admin.app')

@section('title', translate('the_pages_of_the_shop_in_the_search'))

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('the_pages_of_the_shop_in_the_search')" :subtitle="translate('the_title_the_text_and_the_picture_each_page_is_found_and_shared_with')">
            <x-slot:actions>
                <button class="k-btn k-btn--primary" data-bs-toggle="modal" data-bs-target="#page-add-modal" type="button"><x-k.icon name="plus" :size="17" /> {{ translate('add_a_page') }}</button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.seo-settings._inline-menu')

        <section class="k-pane k-search-sheet k-search-sheet--first">
            <div>
                <h2>{{ translate('for_every_page_that_has_no_words_of_its_own') }}</h2>
                <p>{{ $defaultPageData ? translate('these_words_stand_in_for_them') : translate('write_the_words_that_stand_in_for_them') }}</p>
                <a class="k-btn {{ $defaultPageData ? 'k-btn--ghost' : 'k-btn--primary' }}" href="{{ route('admin.seo-settings.robots-meta-content.page-content-view', ['page_name' => 'default']) }}">{{ $defaultPageData ? translate('edit') : translate('write_them') }}</a>
            </div>
            @include('admin-views.seo-settings.partials._in-search', ['title' => $defaultPageData?->meta_title ?: getWebConfig(name: 'company_name'), 'text' => $defaultPageData?->meta_description])
        </section>

        <section class="k-pane k-search-sheet">
            @if(count($pageListData) > 0)
                <ol class="k-search-sheet__list">
                    @foreach($pageListData as $pageListSingle)
                        <li>
                            @include('admin-views.seo-settings.partials._in-search', [
                                'title' => $pageListSingle['meta_title'] ?: translate($pageListSingle['page_title']),
                                'text' => $pageListSingle['meta_description'],
                                'address' => $pageListSingle['page_url'],
                            ])
                            <div class="k-search-sheet__mend">
                                <p><b>{{ translate($pageListSingle['page_title']) }}</b>
                                    <span>{{ $pageListSingle['index'] === 'noindex' ? translate('it_is_hidden_from_the_search') : ($pageListSingle['meta_title'] ? translate('it_has_words_of_its_own') : translate('it_has_no_words_of_its_own')) }}</span></p>
                                <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.seo-settings.robots-meta-content.page-content-view', ['page_name' => $pageListSingle['page_name']]) }}">{{ $pageListSingle['meta_title'] ? translate('edit') : translate('write_them') }}</a>
                                @if ($pageListSingle['page_url'])
                                    <a href="{{ $pageListSingle['page_url'] ? $pageListSingle['page_url'] : 'javascript:' }}" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" target="_blank" aria-label="{{ translate('open_the_page') }}" title="{{ translate('open_the_page') }}"><x-k.icon name="external" :size="16" /></a>
                                @endif
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon {{ getDemoModeFormButton(type: 'class') }}" aria-label="{{ translate('delete') }}" title="{{ translate('delete') }}"
                                   data-by-post href="{{ config('app.mode') != 'demo' ? route('admin.seo-settings.robots-meta-content.delete-page', ['id' => $pageListSingle['id']]) : 'javascript:' }}"><x-k.icon name="trash" :size="16" /></a>
                            </div>
                        </li>
                    @endforeach
                </ol>
                <div class="k-search-pages">{{ $pageListData->links() }}</div>
            @else
                <x-k.empty scene="card" :title="translate('no_page_has_words_of_its_own_yet')" :text="translate('add_a_page_and_write_how_it_is_found')" />
            @endif
        </section>
    </div>

    <x-k.dialog id="page-add-modal" :title="translate('add_a_page')" size="narrow">
        <form action="{{ route('admin.seo-settings.robots-meta-content.add-page') }}" method="POST">
            @csrf
            <div class="modal-body k-road-form">
                <x-k.field :label="translate('which_page')" for="robotsMetaContentPageSelect">
                    <select class="form-select" name="page_name" required id="robotsMetaContentPageSelect">
                        @foreach($pageList as $pageRoute => $pageInfo)
                            <option value="{{ $pageRoute }}">{{ translate($pageInfo['title']) }}</option>
                        @endforeach
                    </select>
                </x-k.field>
                <x-k.field :label="translate('its_address')" for="robotsMetaContentPageUrl">
                    <input type="url" class="form-control" name="page_url" id="robotsMetaContentPageUrl" dir="ltr" value="{{ $pageList[array_key_first($pageList)]['route'] }}" readonly>
                </x-k.field>
            </div>
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button type="{{ config('app.mode') != 'demo' ? 'submit' : 'button' }}" class="k-btn k-btn--primary {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('add_a_page') }}</button>
            </div>
        </form>
    </x-k.dialog>
    <span id="robotsMetaContentPageURoutes"
        @foreach($pageList as $pageRoute => $pageInfo)
            data-{{ strtolower($pageRoute) }}="{{ $pageInfo['route'] ?? '' }}"
        @endforeach
    ></span>
@endsection
