@extends('layouts.admin.app')

@section('title', translate('addresses_not_found'))

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('addresses_not_found')" :subtitle="translate('people_asked_for_them_and_no_page_stood_there_lead_them_to_the_page_that_took_its_place')" />
        @include('admin-views.seo-settings._inline-menu')

        <form action="{{ route('admin.seo-settings.error-logs.recording') }}" method="post" class="k-pane p-4 mb-3">
            @csrf
            <label class="d-flex align-items-center justify-content-between gap-3 mb-0" for="is-recorded">
                <span class="d-grid gap-1"><b>{{ translate('write_down_addresses_that_lead_nowhere') }}</b><small>{{ translate('the_last_thousand_are_kept_and_what_only_scanners_ask_for_is_left_out') }}</small></span>
                <input type="checkbox" class="k-switch" id="is-recorded" name="is_recorded" value="1" @checked($isRecorded)>
            </label>
            <div class="d-flex justify-content-end mt-3">
                <button type="{{ getDemoModeFormButton(type: 'button') }}" class="{{ getDemoModeFormButton(type: 'class') }} k-btn k-btn--primary k-btn--sm">{{ translate('save') }}</button>
            </div>
        </form>

        <section class="k-pane k-roads" data-k-lost>
            @if (count($errorLogs) == 0)
                <x-k.empty scene="door" :title="$isRecorded ? translate('every_address_led_somewhere') : translate('no_address_is_written_down')" :text="$isRecorded ? translate('an_address_somebody_asks_for_in_vain_will_stand_here') : translate('switch_it_on_to_see_which_links_lead_nowhere')" />
            @else
                <header class="k-roads__head">
                    <label class="k-roads__all"><input type="checkbox" id="master-check-box" class="form-check-input"> <span>{{ translate('all_on_this_page') }}</span></label>
                    <span class="k-roads__many">{{ translate('addresses') }}: <b class="k-num">{{ $errorLogs->total() }}</b></span>
                    <button data-bs-toggle="modal" data-bs-target="#cleanErrorLog" type="button" class="k-btn k-btn--danger k-btn--sm d-none {{ getDemoModeFormButton(type: 'class') }}" id="clear-all-log"><x-k.icon name="trash" :size="16" /> {{ translate('delete_the_chosen_ones') }}: <b class="k-num" data-k-chosen>0</b></button>
                </header>
                <ul class="k-roads__list">
                    @foreach ($errorLogs as $errorLog)
                        @php
                            $asked = (string) $errorLog['url'];
                            $path = preg_replace('~^https?://[^/]+~', '', $asked) ?: '/';
                        @endphp
                        <li @class(['k-road', 'k-road--lost' => !$errorLog['redirect_url'], 'k-road--for-now' => (int) $errorLog['redirect_status'] === 302])>
                            <input type="checkbox" class="row-check-box form-check-input" value="{{ $errorLog['id'] }}" aria-label="{{ $path }}">
                            <div class="k-road__way">
                                <p class="k-road__from"><bdi dir="ltr" title="{{ $asked }}">{{ $path }}</bdi></p>
                                <i class="k-road__line" aria-hidden="true"></i>
                                <p class="k-road__to">
                                    @if ($errorLog['redirect_url'])
                                        <bdi dir="ltr">{{ $errorLog['redirect_url'] }}</bdi>
                                        <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon edit-redirect-link" data-id="{{ $errorLog['id'] }}" data-k-from="{{ $path }}" data-redirect-url="{{ $errorLog['redirect_url'] }}" data-redirect-status="{{ $errorLog['redirect_status'] }}" aria-label="{{ translate('edit_link') }}" title="{{ translate('edit_link') }}"><x-k.icon name="edit" :size="16" /></button>
                                    @else
                                        <button type="button" class="k-btn k-btn--ghost k-btn--sm add-redirect-link" data-id="{{ $errorLog['id'] }}" data-k-from="{{ $path }}">{{ translate('lead_it_somewhere') }}</button>
                                    @endif
                                </p>
                            </div>
                            <p class="k-road__about">
                                <span>{{ translate('times_it_was_asked_for') }}: <b class="k-num">{{ number_format((int) $errorLog['hit_counts']) }}</b></span>
                                <span>{{ dateForItsReaders(date: $errorLog['updated_at'], format: 'j M Y, g:i A') }}</span>
                            </p>
                            <div class="k-road__do">
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon {{ config('app.mode') != 'demo' ? 'delete-data' : 'call-demo-alert' }}" href="javascript:" data-id="error-logs-{{ $errorLog['id'] }}" aria-label="{{ translate('delete') }}" title="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></a>
                                <form action="{{ route('admin.seo-settings.error-logs.index',['id'=>$errorLog['id']]) }}" method="post" id="error-logs-{{ $errorLog['id'] }}">
                                    @csrf @method('delete')
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="k-search-pages">{{ $errorLogs->links() }}</div>
            @endif
        </section>
    </div>

    <x-k.dialog id="add-edit-modal" :title="translate('where_should_it_lead')" size="narrow">
        <form action="{{ route('admin.seo-settings.error-logs.index') }}" method="post">
            @csrf
            <input name="id" hidden>
            <div class="modal-body k-road-form" data-k-bench>
                <p class="k-road-form__from"><bdi dir="ltr" data-k-lost-from></bdi></p>
                <i class="k-road__line k-road__line--down" data-k-follows="redirect_status" aria-hidden="true"></i>
                <x-k.field :label="translate('the_new_address')" for="redirect_url">
                    <input type="text" class="form-control" id="redirect_url" name="redirect_url" dir="ltr" placeholder="/products">
                </x-k.field>
                <fieldset class="k-engines">
                    <legend>{{ translate('for_how_long') }}</legend>
                    <div class="k-answers">
                        <label class="k-answer"><input type="radio" value="301" name="redirect_status" id="logs_redirect_status_301" checked><span>{{ translate('for_good') }}</span></label>
                        <label class="k-answer"><input type="radio" value="302" name="redirect_status" id="logs_redirect_status_302"><span>{{ translate('only_for_now') }}</span></label>
                    </div>
                </fieldset>
            </div>
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" class="{{ getDemoModeFormButton(type: 'class') }} k-btn k-btn--primary submit-button">{{ translate('save') }}</button>
            </div>
        </form>
    </x-k.dialog>

    <x-k.dialog id="cleanErrorLog" size="narrow" :title="translate('delete_the_chosen_addresses')" :lead="translate('roads_that_were_drawn_from_them_go_with_them')">
        <form action="{{ config('app.mode') != 'demo' ? route('admin.seo-settings.error-logs.delete-selected-error-logs') : 'javascript:'}}" method="post">
            @csrf @method('delete')
            <div id="selected-ids"></div>
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('No') }}</button>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--danger {{ getDemoModeFormButton(type: 'class') }}" data-bs-dismiss="modal">{{ translate('Yes_Delete') }}</button>
            </div>
        </form>
    </x-k.dialog>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/error-logs.js') }}"></script>
@endpush
