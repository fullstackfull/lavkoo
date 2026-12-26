@extends('layouts.admin.app')

@section('title', translate('ready_made_themes'))

@section('content')
    <div class="content container-fluid">
        @include('admin-views.app-builder._nav', ['current' => 'templates'])

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card h-100">
                    <div class="card-header">
                        <h5 class="mb-0">{{ translate('ready_made_themes') }}</h5>
                        <small class="text-muted">{{ translate('each_one_opens_as_a_new_draft_and_changes_nothing_customers_see') }}</small>
                    </div>
                    <div class="card-body">
                        @include('admin-views.theme.partials._ready-made-themes')
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">{{ translate('design_files') }}</h5></div>
                    <div class="card-body">
                        {{-- Export what is composed, carry it to another installation, import it there.
                             The same three actions Theme Management offers, reachable from where the
                             composing happens. --}}
                        @if ($exportable)
                            <a href="{{ route('admin.theme.version.export', ['version_id' => $exportable->id]) }}"
                               class="btn btn-outline-secondary w-100 mb-2">
                                {{ translate('export_the_current_experience') }}
                            </a>
                        @endif

                        @if ($editable)
                            <form action="{{ route('admin.theme.import') }}" method="post"
                                  enctype="multipart/form-data" class="mb-2">
                                @csrf
                                <label class="form-label" for="ab-theme-file">{{ translate('import_a_design_file') }}</label>
                                <input type="file" data-picture="theme_file" id="ab-theme-file" name="theme_file" class="form-control mb-2"
                                       accept=".json,application/json" required>
                                <button type="submit" class="btn btn-outline-secondary w-100">{{ translate('import') }}</button>
                                <small class="text-muted d-block mt-1">
                                    {{ translate('an_imported_file_becomes_a_new_draft_and_what_customers_see_stays_as_it_is_until_you_publish_it') }}
                                </small>
                            </form>
                            <x-media-guide for="theme_file" />
                        @endif

                        <a href="{{ route('admin.theme.example') }}" class="btn btn-link w-100">
                            {{ translate('download_an_example_file') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
