@extends('layouts.admin.app')

@section('title', translate('Sitemap'))

@php
    $isWritten = $lastTime['is_written'] ?? null;
    $wasWritten = isset($lastTime['written_at']) ? dateForItsReaders(date: $lastTime['written_at'], format: 'j F Y, g:i A') : null;
    $wasWrittenBy = match ($lastTime['by'] ?? null) {
        'by_hand' => translate('drawn_here_by_hand'),
        'of_the_day' => translate('drawn_by_the_shop_itself'),
        'uploaded' => translate('a_map_of_your_own_which_stays_until_you_draw_one'),
        default => null,
    };
@endphp

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Sitemap')" :subtitle="translate('a_list_of_every_page_that_search_engines_go_by_when_they_visit')" />
        @include('admin-views.seo-settings._inline-menu')

        <section class="k-pane k-map">
            <div class="k-map__ways">
                <button type="button" id="{{ config('app.mode') != 'demo' ? 'generateAndDownloadSitemap' : '' }}" data-route="{{ route('admin.seo-settings.sitemap-generate-download') }}" class="k-map__way {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">
                    <x-k.icon name="download" :size="24" />
                    <b>{{ translate('draw_it_and_take_it_along') }}</b>
                    <span>{{ translate('the_map_robots_read_stays_as_it_is') }}</span>
                    <span class="k-map__turns" role="status" id="{{ config('app.mode') != 'demo' ? 'generateAndDownloadSitemapSpinner' : '' }}"><span class="visually-hidden">{{ translate('Just_a_second') }}</span></span>
                </button>
                <a data-by-post href="{{ config('app.mode') != 'demo' ? route('admin.seo-settings.sitemap-generate-upload') : 'javascript:' }}" class="k-map__way is-main {{ getDemoModeFormButton(type: 'class') }}">
                    <x-k.icon name="route" :size="24" />
                    <b>{{ translate('draw_it_and_publish_it') }}</b>
                    <span>{{ translate('robots_read_the_new_map_from_now_on') }}</span>
                </a>
                <button type="button" class="k-map__way" data-bs-toggle="modal" data-bs-target="#sitemap-upload-modal">
                    <x-k.icon name="upload" :size="24" />
                    <b>{{ translate('publish_a_map_of_your_own') }}</b>
                    <span>{{ translate('an_xml_file_takes_the_place_of_the_published_one') }}</span>
                </button>
            </div>
            <x-k.facts lines class="mt-3" :items="[
                [translate('the_map_robots_read_was_written'), $wasWritten ?? translate('not_yet_known')],
                [translate('who_wrote_it'), $wasWrittenBy],
                [translate('the_last_try'), $isWritten === null ? null : ($isWritten ? translate('the_map_was_written') : translate('it_failed_and_the_map_before_stays') . ' (' . dateForItsReaders(date: $lastTime['tried_at'], format: 'j F Y, g:i A') . ')')],
                [translate('the_server_may_not_write_this_file'), implode(', ', $unwritableFiles)],
                [translate('when_it_is_drawn_again'), ($lastTime['by'] ?? null) === 'uploaded' ? null : translate('every_night_by_the_shop_itself')],
            ]" />
        </section>

        <section class="k-pane k-kept-words">
            <h2>{{ translate('maps_drawn_so_far') }} <span class="k-tab__count k-num">{{ $siteMapList->total() }}</span></h2>
            @if ($siteMapList->isEmpty())
                <x-k.empty scene="pin" :title="translate('no_map_has_been_drawn_yet')" />
            @else
                <ul class="k-maps">
                    @foreach($siteMapList as $siteMap)
                        <li>
                            <span class="k-paper-file" data-k-kind="xml" aria-hidden="true">XML</span>
                            <div>
                                <b>{{ dateForItsReaders(date: $siteMap['created_at'], format: 'j F Y') }}</b>
                                <span class="k-apart"><span>{{ dateForItsReaders(date: $siteMap['created_at'], format: 'g:i A') }}</span><bdi dir="ltr">{{ $siteMap['size'] }}</bdi></span>
                                <bdi dir="ltr" class="k-maps__name">{{ $siteMap['name'] }}</bdi>
                            </div>
                            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon {{ getDemoModeFormButton(type: 'class') }}" aria-label="{{ translate('download') }}" title="{{ translate('download') }}"
                               href="{{ config('app.mode') != 'demo' ? route('admin.seo-settings.sitemap-download', ['path' => base64_encode($siteMap['name'])]) : 'javascript:' }}"><x-k.icon name="download" :size="16" /></a>
                            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon {{ getDemoModeFormButton(type: 'class') }}" aria-label="{{ translate('delete') }}" title="{{ translate('delete') }}"
                               data-by-post href="{{ config('app.mode') != 'demo' ? route('admin.seo-settings.sitemap-delete', ['path' => base64_encode($siteMap['name'])]) : 'javascript:' }}"><x-k.icon name="trash" :size="16" /></a>
                        </li>
                    @endforeach
                </ul>
                <div class="k-search-pages">{{ $siteMapList->links() }}</div>
            @endif
        </section>
    </div>
    @include("admin-views.seo-settings._sitemap-upload-modal")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/business-settings.js') }}"></script>
@endpush
