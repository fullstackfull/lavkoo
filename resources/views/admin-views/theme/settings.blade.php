@extends('layouts.admin.app')

@section('title', translate('logo_and_icon_of_the_store'))

@section('content')
    <div class="content container-fluid">
        <x-ui.page-header title="logo_and_icon_of_the_store">
            <a href="{{ route('admin.theme.index') }}" class="btn btn-outline-secondary">{{ translate('Theme_Management') }}</a>
            @if($version)
                <a href="{{ route('admin.theme.builder.index', ['version' => $version->id]) }}" class="btn btn-primary">
                    {{ translate('Open_Theme_Builder') }}
                </a>
            @endif
        </x-ui.page-header>

        @if(!$version)
            <x-ui.empty-state title="no_theme_version_is_available_create_a_theme_first" icon="fi-rr-palette">
                <a href="{{ route('admin.theme.index') }}" class="btn btn-sm btn-primary">{{ translate('Theme_Management') }}</a>
            </x-ui.empty-state>
        @else
            @unless($editable)
                <div class="alert alert-warning">
                    {{ translate('this_version_is_published_and_read_only_duplicate_it_to_a_draft_to_edit') }}
                </div>
            @endunless

            <p class="text-muted">{{ translate('colours_fonts_sizes_and_motion_are_chosen_in_the_theme_builder') }}</p>

            <form action="{{ route('admin.theme.settings.update') }}" method="post">
                @csrf
                <input type="hidden" name="version_id" value="{{ $version->id }}">

                <div class="row g-3">
                    {{-- Branding --}}
                    <div class="col-lg-8">
                        <div class="card h-100">
                            <div class="card-header"><h5 class="mb-0">{{ translate('branding') }}</h5></div>
                            <div class="card-body">
                                @foreach(['logo', 'mobile_logo', 'favicon'] as $field)
                                    <div class="form-group">
                                        <label class="form-label" for="branding-{{ $field }}">{{ translate($field) }}</label>
                                        <input type="text" dir="ltr" id="branding-{{ $field }}"
                                               name="settings[branding][{{ $field }}]"
                                               class="form-control" @disabled(!$editable)
                                               value="{{ $settings['branding'][$field] ?? '' }}"
                                               placeholder="https://…">

                                        {{-- Click an uploaded image to fill the field above. Without this the
                                             upload feature would only produce a URL to copy by hand. --}}
                                        @if($editable && $assets->isNotEmpty())
                                            <div class="d-flex flex-wrap gap-2 mt-2">
                                                @foreach($assets as $asset)
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-secondary p-1 js-pick-theme-asset"
                                                            data-target="branding-{{ $field }}"
                                                            data-url="{{ $asset->url }}"
                                                            title="{{ $asset->label ?? $asset->mime_type }}">
                                                        <img src="{{ $asset->url }}" alt="{{ $asset->label ?? translate('theme_image') }}"
                                                             style="width:34px;height:34px;object-fit:contain;">
                                                    </button>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                                <div class="row">
                                    @foreach(['logo_width', 'logo_height'] as $field)
                                        <div class="col-6 form-group">
                                            <label class="form-label" for="branding-{{ $field }}">{{ translate($field) }}</label>
                                            <input type="number" id="branding-{{ $field }}" name="settings[branding][{{ $field }}]"
                                                   class="form-control" @disabled(!$editable)
                                                   value="{{ $settings['branding'][$field] ?? '' }}">
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @if($editable)
                    <div class="d-flex gap-2 mt-3">
                        <button type="submit" class="btn btn-primary">{{ translate('save_draft') }}</button>
                        <span class="text-muted small align-self-center">
                            {{ translate('changes_apply_to_the_storefront_only_after_you_publish_the_draft') }}
                        </span>
                    </div>
                @endif
            </form>
        @endif
    </div>
@endsection

@push('script')
    <script>
        // Fill a branding URL field from an uploaded theme image. Delegated so it survives the
        // pjax navigation this admin uses, and written without jQuery/Bootstrap so it does not
        // depend on which of the two Bootstrap majors this page happens to load.
        document.addEventListener('click', function (event) {
            var picker = event.target.closest ? event.target.closest('.js-pick-theme-asset') : null;
            if (!picker) {
                return;
            }
            var field = document.getElementById(picker.getAttribute('data-target'));
            if (!field) {
                return;
            }
            field.value = picker.getAttribute('data-url') || '';
            field.dispatchEvent(new Event('change', {bubbles: true}));
        });
    </script>
@endpush
