@extends('layouts.admin.app')

@section('title', translate('logo_and_icon_of_the_store'))

@section('content')
    <div class="content container-fluid k-studio">
        <x-k.area name="studio" script />
        <x-k.page-header :title="translate('logo_and_icon_of_the_store')" :subtitle="translate('colours_fonts_sizes_and_motion_are_chosen_in_the_theme_builder')">
            <x-slot:actions>
                <a href="{{ route('admin.theme.index') }}" class="k-btn k-btn--secondary">{{ translate('Theme_Management') }}</a>
                @if($version)
                    <a href="{{ route('admin.theme.builder.index', ['version' => $version->id]) }}" class="k-btn k-btn--secondary">{{ translate('Open_Theme_Builder') }}</a>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @if(!$version)
            <x-k.empty scene="door" :title="translate('no_theme_version_is_available_create_a_theme_first')">
                <x-slot:action><a href="{{ route('admin.theme.index') }}" class="k-btn k-btn--primary">{{ translate('Theme_Management') }}</a></x-slot:action>
            </x-k.empty>
        @else
            @unless($editable)
                <p class="k-under__said"><x-k.icon name="lock" :size="18" /> {{ translate('this_version_is_published_and_read_only_duplicate_it_to_a_draft_to_edit') }}</p>
            @endunless

            {{-- The sign over the door: what is written here hangs at the head of the app at once, in the small shop beside it. --}}
            <form action="{{ route('admin.theme.settings.update') }}" method="post" class="k-sign" data-k-sign>
                @csrf
                <input type="hidden" name="version_id" value="{{ $version->id }}">

                <div class="k-sign__over" aria-hidden="true">
                    <div class="k-window">
                        <div class="k-window__bar">
                            <span class="k-sign__tab"><img src="{{ getStorageImages(path: getWebConfig(name: 'company_fav_icon'), type: 'backend-logo') }}" alt=""><i></i></span>
                            <span class="k-window__address">{{ preg_replace('#^https?://#', '', url('/')) }}</span>
                        </div>
                        <div class="k-sign__site"><img src="{{ app(\App\Services\Theme\UploadedLogos::class)->areWorn() ? getStorageImages(path: getWebConfig(name: 'company_web_logo'), type: 'logo') : dynamicAsset('public/assets/lavkoo/brand/lavkoo-logo-green.svg') }}" alt=""><span><i></i><i></i><i></i></span></div>
                        <div class="k-pagephone__drawn"><x-k.shape of="hero" /></div>
                    </div>
                    <div class="k-phone"><div class="k-phone__screen">
                        <div class="k-sign__head"><img data-k-sign-shown data-k-sign-ours="{{ dynamicAsset('public/assets/lavkoo/brand/lavkoo-logo-green.svg') }}" src="{{ dynamicAsset('public/assets/lavkoo/brand/lavkoo-logo-green.svg') }}" alt=""></div>
                        <div class="k-pagephone__drawn">@foreach (['hero', 'circles', 'rail', 'tiles'] as $shape)<x-k.shape :of="$shape" />@endforeach</div>
                    </div></div>
                </div>

                <div class="k-sign__fields">
                    <h2 class="k-title">{{ translate('branding') }}</h2>
                    @foreach(['logo', 'mobile_logo', 'favicon'] as $field)
                        <div class="k-sign__field">
                            <x-k.field :label="translate($field)" for="branding-{{ $field }}" :hint="match ($field) {
                                'logo' => translate('the_app_shows_it_when_there_is_no_logo_for_the_phone'), 'mobile_logo' => translate('this_one_stands_at_the_head_of_the_app'), default => null,
                            }">
                                <input type="text" dir="ltr" id="branding-{{ $field }}"
                                       name="settings[branding][{{ $field }}]"
                                       class="k-input" @disabled(!$editable)
                                       value="{{ $settings['branding'][$field] ?? '' }}"
                                       placeholder="https://…" data-k-sign-from="{{ $field }}">
                            </x-k.field>
                            <p class="k-sign__broken" data-k-sign-broken hidden role="status">{{ translate('no_picture_opens_at_this_address') }}</p>
                            {{-- Click an uploaded image to fill the field above. Without this the upload feature would only produce a URL to copy by hand. --}}
                            @if($editable && $assets->isNotEmpty())
                                <div class="k-sign__shelf">
                                    @foreach($assets as $asset)
                                        <button type="button"
                                                class="js-pick-theme-asset"
                                                data-target="branding-{{ $field }}"
                                                data-url="{{ $asset->url }}"
                                                title="{{ $asset->label ?? $asset->mime_type }}">
                                            <img src="{{ $asset->url }}" alt="{{ $asset->label ?? translate('theme_image') }}" loading="lazy" decoding="async">
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                    @if($editable && $assets->isEmpty())
                        <p class="k-sign__more">{{ translate('pictures_you_upload_to_the_design_can_be_chosen_here') }} <a href="{{ route('admin.app-builder.media') }}">{{ translate('upload_an_image') }}</a></p>
                    @endif
                    <div class="k-sign__size">
                        @foreach(['logo_width', 'logo_height'] as $field)
                            <x-k.field :label="translate($field)" for="branding-{{ $field }}">
                                <input type="number" id="branding-{{ $field }}" name="settings[branding][{{ $field }}]"
                                       class="k-input" @disabled(!$editable)
                                       value="{{ $settings['branding'][$field] ?? '' }}">
                            </x-k.field>
                        @endforeach
                    </div>
                    @if($editable)
                        <div class="k-sign__save">
                            <button type="submit" class="k-btn k-btn--primary k-btn--lg">{{ translate('save_draft') }}</button>
                            <p>{{ translate('changes_apply_to_the_storefront_only_after_you_publish_the_draft') }}</p>
                        </div>
                    @endif
                    <p class="k-sign__more">{{ translate('the_logo_and_the_icon_of_the_website_are_changed_in') }} <a href="{{ route('admin.business-settings.website-setup') }}">{{ translate('website_setup') }}</a></p>
                </div>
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
