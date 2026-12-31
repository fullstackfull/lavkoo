@extends('layouts.admin.app')

@section('title', translate('moved_addresses'))

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('moved_addresses')" :subtitle="translate('whoever_comes_to_the_old_address_is_led_to_the_new_one')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-k-road-new><x-k.icon name="plus" :size="17" /> {{ translate('a_new_road') }}</button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.seo-settings._inline-menu')

        <section class="k-pane k-roads">
            <header class="k-roads__head">
                <h2>{{ translate('the_roads') }} <span class="k-tab__count k-num">{{ $redirects->total() }}</span></h2>
                <form action="{{ route('admin.seo-settings.redirects.index') }}" method="get" class="k-roads__find" role="search">
                    <x-k.icon name="search" :size="17" />
                    <input type="search" name="searchValue" class="form-control" value="{{ $search }}" placeholder="{{ translate('part_of_an_address') }}" aria-label="{{ translate('part_of_an_address') }}" dir="auto">
                    <button type="submit" class="k-btn k-btn--ghost k-btn--sm">{{ translate('search') }}</button>
                </form>
            </header>
            @if ($redirects->isEmpty())
                @if ($search)
                    <x-k.empty scene="search_none" :title="translate('no_road_has_this_in_its_address')" />
                @else
                    <x-k.empty scene="door" :title="translate('no_address_has_moved_yet')" :text="translate('lead_an_old_address_to_the_page_that_took_its_place')" />
                @endif
            @else
                <ul class="k-roads__list">
                    @foreach ($redirects as $redirect)
                        <li @class(['k-road', 'is-off' => !$redirect->is_active, 'k-road--for-now' => (int) $redirect->status_code === 302])>
                            <div class="k-road__way">
                                <p class="k-road__from"><bdi dir="ltr">{{ $redirect->from_path }}</bdi>@if ($redirect->match_type === 'prefix')<span>{{ translate('and_all_below_it') }}</span>@endif</p>
                                <i class="k-road__line" aria-hidden="true"></i>
                                <p class="k-road__to"><bdi dir="ltr">{{ $redirect->to_path }}</bdi></p>
                            </div>
                            <p class="k-road__about">
                                <span>{{ match ((int) $redirect->status_code) { 302 => translate('only_for_now'), 410 => translate('the_product_was_deleted_and_its_page_says_so'), default => translate('for_good') } }}</span>
                                <span>{{ translate('led') }}: <b class="k-num">{{ number_format((int) $redirect->hits) }}</b></span>
                                @if ($redirect->note)<span><bdi>{{ Str::startsWith($redirect->note, 'Auto-created after') ? translate('made_by_the_shop_when_the_address_changed') : $redirect->note }}</bdi></span>@endif
                            </p>
                            <div class="k-road__do">
                                <a data-by-post href="{{ route('admin.seo-settings.redirects.status', ['id' => $redirect->id, 'status' => $redirect->is_active ? 0 : 1]) }}" class="k-road__switch"
                                   role="switch" aria-checked="{{ $redirect->is_active ? 'true' : 'false' }}" aria-label="{{ translate('active') }}"><i></i></a>
                                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon redirect-edit" aria-label="{{ translate('edit') }}" title="{{ translate('edit') }}"
                                        data-id="{{ $redirect->id }}"
                                        data-from="{{ $redirect->from_path }}"
                                        data-to="{{ $redirect->to_path }}"
                                        data-status="{{ $redirect->status_code }}"
                                        data-match="{{ $redirect->match_type }}"
                                        data-note="{{ $redirect->note }}"
                                        data-active="{{ $redirect->is_active ? 1 : 0 }}"
                                        data-action="{{ route('admin.seo-settings.redirects.update', ['id' => $redirect->id]) }}"><x-k.icon name="edit" :size="16" /></button>
                                <a data-by-post href="{{ route('admin.seo-settings.redirects.delete', ['id' => $redirect->id]) }}" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" aria-label="{{ translate('delete') }}" title="{{ translate('delete') }}" data-k-surely="{{ $redirect->from_path }}"><x-k.icon name="trash" :size="16" /></a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($redirects->hasPages())
                <div class="k-search-pages">{{ $redirects->links() }}</div>
            @endif
        </section>
    </div>

    <div class="modal fade k-dialog" id="k-road-dialog" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="redirect-form-title" aria-hidden="true" @if ($errors->any()) data-k-open-now @endif>
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form id="redirect-form" class="modal-content" action="{{ route('admin.seo-settings.redirects.store') }}" method="post" data-k-road-form data-k-add="{{ translate('a_new_road') }}" data-k-change="{{ translate('change_the_road') }}">
                @csrf
                <button type="button" class="k-dialog__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
                <header class="k-dialog__head"><h2 id="redirect-form-title">{{ translate('a_new_road') }}</h2></header>
                <div class="modal-body k-road-form" data-k-bench>
                    <x-k.field :label="translate('the_old_address')" for="from_path" required :hint="translate('only_what_stands_after_the_name_of_the_shop')">
                        <input type="text" name="from_path" id="from_path" class="form-control" dir="ltr" placeholder="/old-product" value="{{ old('from_path') }}" maxlength="191" required>
                    </x-k.field>
                    <i class="k-road__line k-road__line--down" data-k-follows="status_code" aria-hidden="true"></i>
                    <x-k.field :label="translate('the_new_address')" for="to_path" required>
                        <input type="text" name="to_path" id="to_path" class="form-control" dir="ltr" placeholder="/new-product" value="{{ old('to_path') }}" maxlength="2048" required>
                    </x-k.field>
                    <x-k.line kind="middle" :label="translate('for_how_long')" for="status_code" :hint="translate('for_good_tells_the_search_engine_to_forget_the_old_address')">
                        <x-k.choose for="status_code" look="words" :label="translate('for_how_long')"><x-k.choice value="301">{{ translate('for_good') }}</x-k.choice><x-k.choice value="302">{{ translate('only_for_now') }}</x-k.choice></x-k.choose>
                        <select name="status_code" id="status_code" class="form-select">
                            <option value="301" @selected(old('status_code') != 302)>{{ translate('for_good') }}</option>
                            <option value="302" @selected(old('status_code') == 302)>{{ translate('only_for_now') }}</option>
                        </select>
                    </x-k.line>
                    <x-k.line kind="middle" :label="translate('what_is_led')" for="match_type">
                        <x-k.choose for="match_type" look="words" :label="translate('what_is_led')"><x-k.choice value="exact">{{ translate('this_address_only') }}</x-k.choice><x-k.choice value="prefix">{{ translate('all_below_it_too') }}</x-k.choice></x-k.choose>
                        <select name="match_type" id="match_type" class="form-select">
                            <option value="exact" @selected(old('match_type') !== 'prefix')>{{ translate('this_address_only') }}</option>
                            <option value="prefix" @selected(old('match_type') === 'prefix')>{{ translate('all_below_it_too') }}</option>
                        </select>
                    </x-k.line>
                    <x-k.field :label="translate('note')" for="note" :hint="translate('only_you_see_it')">
                        <input type="text" name="note" id="note" class="form-control" maxlength="500" value="{{ old('note') }}" dir="auto">
                    </x-k.field>
                    <x-k.line kind="switch" for="is_active" :label="translate('the_road_is_open')">
                        <label class="switcher"><input type="checkbox" name="is_active" id="is_active" class="switcher_input" value="1" checked><span class="switcher_control"></span></label>
                    </x-k.line>
                </div>
                <div class="modal-footer">
                    <button type="button" id="redirect-cancel-edit" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
                </div>
            </form>
        </div>
    </div>
    @include('admin-views.seo-settings.partials._surely', ['title' => translate('delete_the_redirect'), 'lead' => translate('whoever_opens_the_old_address_no_longer_finds_a_page')])
@endsection
