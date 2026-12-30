@extends('layouts.admin.app')

@section('title', translate('Update') . ': ' . nameForItsReaders($businessPage['title']))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}" rel="stylesheet">
@endpush

@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Update') . ': ' . nameForItsReaders($businessPage['title'])" :subtitle="translate('write_it_as_customers_will_read_it')" :back="route('admin.pages-and-media.list')" :backLabel="translate('Business_Pages')">
            <x-slot:actions>
                @if ($businessPage['status'] != 1)
                    <x-k.button icon="external" disabled>{{ translate('View_URL') }}</x-k.button>
                @else
                    <x-k.button icon="external" :href="route('business-page.view', ['slug' => $businessPage['slug']])" target="_blank" rel="noopener">{{ translate('View_URL') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        <form action="{{ route('admin.pages-and-media.update') }}" method="post" enctype="multipart/form-data" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            <input type="hidden" name="id" value="{{ $businessPage['id'] }}">
            <input type="hidden" name="slug" value="{{ $businessPage['slug'] }}">
            <x-k.bench class="k-bench--side-last">
                @include('admin-views.pages-and-media.partials._sheet')
                <x-slot:side>
                    <section class="k-pane k-folio-side">
                        @if (in_array($businessPage['slug'], ['terms-and-conditions', 'about-us', 'privacy-policy']))
                            <x-k.line :label="translate('customers_read_it')" for="page-status" kind="switch" :hint="translate('every_shop_must_show_this_page_so_it_stays_on')">
                                <label class="switcher" for="page-status">
                                    <input type="checkbox" class="switcher_input" name="status" value="1" id="page-status" checked disabled>
                                    <input type="hidden" name="status" value="1">
                                    <span class="switcher_control"></span>
                                </label>
                            </x-k.line>
                        @else
                            <x-k.line :label="translate('customers_read_it')" for="page-status" kind="switch" :hint="translate('off_it_waits_in_the_panel_and_nobody_else_sees_it')">
                                <label class="switcher" for="page-status">
                                    <input type="checkbox" class="switcher_input" name="status" value="1" id="page-status" {{ $businessPage['status'] ? 'checked' : '' }}>
                                    <span class="switcher_control"></span>
                                </label>
                            </x-k.line>
                        @endif
                        <dl class="k-folio-side__facts">
                            <div><dt>{{ translate('its_address') }}</dt><dd dir="ltr">/business-page/{{ $businessPage['slug'] }}</dd></div>
                            @if($businessPage['updated_at'])<div><dt>{{ translate('last_changed') }}</dt><dd class="k-num">{{ dateForItsReaders($businessPage['updated_at'], 'j F Y') }}</dd></div>@endif
                        </dl>
                        @unless ($addressStays)<p class="k-folio-side__note" data-k-title-moves="{{ $businessPage['title'] }}" hidden>{{ translate('a_new_title_makes_a_new_address_and_links_to_the_old_one_stop_opening') }}</p>@endunless
                        <x-k.step-up id="page-text" action="legal_page" class="k-folio-side__proof" />
                    </section>
                </x-slot:side>
            </x-k.bench>

            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
        <form id="admin-page-setup-delete-form-{{ $businessPage['id'] }}" method="POST" action="{{ route('admin.pages-and-media.delete.image') }}">
            @csrf
            <input type="hidden" name="id" value="{{ $businessPage['id'] }}">
        </form>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/business-pages-quill-editor-init.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/pages-and-media/page-setup-update.js') }}"></script>
@endpush
