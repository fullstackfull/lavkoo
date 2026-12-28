@extends('layouts.admin.app')

@section('title', translate('ready_made_themes'))

@section('content')
    <div class="content container-fluid k-studio">
        @include('admin-views.app-builder._nav', ['current' => 'templates', 'title' => translate('ready_made_themes'), 'subtitle' => translate('each_one_opens_as_a_new_draft_and_changes_nothing_customers_see')])

        @include('admin-views.theme.partials._ready-made-themes')

        {{-- Export what is composed, carry it to another installation, import it there. The same three actions the page of the design offers, reachable from where the composing happens. --}}
        <section class="k-carry" aria-labelledby="ab-files">
            <div class="k-carry__out">
                <h2 class="k-title" id="ab-files">{{ translate('design_files') }}</h2>
                <div class="k-carry__ways">
                    @if ($exportable)
                        <a href="{{ route('admin.theme.version.export', ['version_id' => $exportable->id]) }}" class="k-btn k-btn--secondary"><x-k.icon name="download" :size="17" /> {{ translate('export_the_current_experience') }}</a>
                    @endif
                    <a href="{{ route('admin.theme.example') }}" class="k-btn k-btn--ghost">{{ translate('download_an_example_file') }}</a>
                </div>
            </div>
            @if ($editable)
                <form action="{{ route('admin.theme.import') }}" method="post" enctype="multipart/form-data" class="k-carry__in">
                    @csrf
                    <label class="k-letterbox" data-k-letterbox for="ab-theme-file">
                        <x-k.icon name="file" :size="26" />
                        <span data-k-letterbox-name>{{ translate('choose_the_file_of_a_design_or_drop_it_here') }}</span>
                        <input type="file" data-picture="theme_file" id="ab-theme-file" name="theme_file" accept=".json,application/json" required aria-label="{{ translate('import_a_design_file') }}">
                    </label>
                    <x-media-guide for="theme_file" />
                    <p class="k-cutting__safe">{{ translate('an_imported_file_becomes_a_new_draft_and_what_customers_see_stays_as_it_is_until_you_publish_it') }}</p>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('import') }}</button>
                </form>
            @endif
        </section>
    </div>
@endsection
