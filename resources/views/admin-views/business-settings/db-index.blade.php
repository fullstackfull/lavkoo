@extends('layouts.admin.app')

@section('title', translate('empty_the_database'))

@section('content')
    @php $shelves = \App\Services\Database\ShelvesOfTheDatabase::of(tables: $tables, rows: $rows); @endphp
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('empty_the_database')" />
        @include('admin-views.system-setup.system-settings-inline-menu')

        <form action="{{ route('admin.system-setup.clean-db') }}" method="post" class="clean-database-form k-emptying" enctype="multipart/form-data"
              data-k-emptying data-k-tables="{{ translate('tables') }}" data-k-rows="{{ translate('entries_in_a_table') }}">
            @csrf
            <section class="k-emptying__warns">
                <x-k.icon name="alert" :size="26" />
                <div>
                    <h2>{{ translate('what_is_emptied_here_is_gone_for_good') }}</h2>
                    <p>{{ translate('take_a_backup_first_other_parts_of_the_shop_may_still_point_at_what_you_empty') }}</p>
                </div>
            </section>

            <div class="k-pane k-sheet">
                <div class="k-emptying__find">
                    <div class="k-search">
                        <x-k.icon name="search" :size="18" />
                        <input type="search" class="k-input" data-k-emptying-find autocomplete="off" aria-label="{{ translate('find_a_table') }}" placeholder="{{ translate('find_a_table') }}">
                    </div>
                    <label class="k-emptying__all"><input type="checkbox" class="form-check-input" data-k-emptying-all>{{ translate('show_the_empty_ones_too') }}</label>
                </div>
                @foreach ($shelves as $shelf => $itsTables)
                    <details class="k-shelf" data-k-shelf>
                        <summary>
                            <b>{{ translate($shelf) }}</b>
                            <span>{{ translate('tables') }}: {{ count($itsTables) }}</span>
                            <span>{{ translate('entries_in_a_table') }}: <bdi>{{ number_format(array_sum(array_column($itsTables, 'rows'))) }}</bdi></span>
                            <i class="k-shelf__chosen" data-k-shelf-chosen hidden></i>
                            <x-k.icon name="chevron-down" :size="18" />
                        </summary>
                        <div class="k-shelf__tables">
                            @foreach ($itsTables as $key => $one)
                                @php
                                    $table = $one['table'];
                                    $itsName = translate(str_replace('_', ' ', $table));
                                    $isNamed = app()->getLocale() === 'en' || preg_match('/[^\x00-\x7F]/', $itsName);
                                @endphp
                                <label class="k-shelf__table" for="business_section_{{ $key }}" data-k-table="{{ $table }} {{ $itsName }}" data-k-in-it="{{ $one['rows'] }}">
                                    <input type="checkbox" name="tables[]" value="{{ $table }}" class="form-check-input checkbox--input" id="business_section_{{ $key }}">
                                    <span>@if ($isNamed)<b>{{ $itsName }}</b>@endif<code dir="ltr">{{ $table }}</code></span>
                                    <em>{{ $one['rows'] ? number_format($one['rows']) : translate('empty') }}</em>
                                </label>
                            @endforeach
                        </div>
                    </details>
                @endforeach
                <div class="k-emptying__none" data-k-emptying-none hidden>
                    <x-k.empty scene="search_none" :title="translate('no_table_has_this_name')" />
                </div>
                <div class="k-save k-emptying__bar">
                    <p class="k-save__said" role="status" data-k-emptying-said data-k-none="{{ translate('nothing_is_chosen') }}">{{ translate('nothing_is_chosen') }}</p>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('choose_none') }}</button>
                    @if(config('app.mode') != 'demo')
                        <button type="button" class="k-btn k-btn--danger" data-bs-toggle="modal" data-bs-target="#cleanDatabaseModal" data-k-emptying-go>{{ translate('empty_what_is_chosen') }}</button>
                    @else
                        <button type="button" class="k-btn k-btn--danger {{ getDemoModeFormButton(type: 'class') }}">{{ translate('empty_what_is_chosen') }}</button>
                    @endif
                </div>
            </div>

            <x-k.dialog id="cleanDatabaseModal" :title="translate('empty_these_tables_for_good')" :lead="translate('it_will_be_permanently_deleted_from_your_database')">
                <div class="modal-body">
                    <ul class="k-emptying__list" data-k-emptying-list data-k-none="{{ translate('nothing_is_chosen') }}"></ul>
                    <x-k.step-up id="clean-db" />
                </div>
                <div class="modal-footer">
                    <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('leave_everything_as_it_is') }}</button>
                    <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--danger {{ getDemoModeFormButton(type: 'class') }}" data-bs-dismiss="modal">{{ translate('empty_for_good') }}</button>
                </div>
            </x-k.dialog>
        </form>
    </div>

    <span class="clean-database-form-msg" data-warning="{{ translate('Warning') }}!" data-warning-msg="{{ translate('Please_select_any_checkbox_first') }}!"></span>

    @include("layouts.admin.partials.offcanvas._clean-database")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/system-setup/system-setup.js') }}"></script>
@endpush
