{{-- Everything a brand is asked for, the same for a new one and for one that is changed. Pass $brand (null for a new one), $language and $defaultLanguage. --}}
@php
    $toldIn = $brand ? $brand['translations']->where('key', 'name')->pluck('value', 'locale') : collect();
    $picture = $brand ? getStorageImages(path: $brand->image_full_url, type: 'backend-brand') : '';
@endphp

<x-k.part :title="translate('the_name_on_the_plate')">
    <div class="k-part__fields k-tree-fields">
        <div class="k-tree-fields__wide">
            <x-k.languages class="lang_tab" :label="translate('the_text_in')">
                @foreach ($language as $lang)
                    <a data-bs-toggle="pill" data-bs-target="#{{ $lang }}-form" role="tab" class="nav-link {{ $lang == $defaultLanguage ? 'active' : '' }}" id="{{ $lang }}-link">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
                @endforeach
            </x-k.languages>
            <div class="tab-content">
                @foreach ($language as $lang)
                    <div class="tab-pane fade {{ $lang == $defaultLanguage ? 'show active' : '' }}" id="{{ $lang }}-form" aria-labelledby="{{ $lang }}-link" role="tabpanel">
                        <x-k.field :label="translate('brand_name')" :for="$lang . '-name'" :required="$lang == $defaultLanguage">
                            <input type="text" name="name[]" id="{{ $lang }}-name" class="form-control k-says-the-name" dir="auto" data-required-msg="{{ translate('brand_name_is_required') }}"
                                   placeholder="{{ translate('ex') }}: {{ \App\Services\Localization\LanguageOfAFolder::isArabic($lang) ? 'بيت زهرة' : 'Bayt Zahra' }}" {{ $lang == $defaultLanguage ? 'required' : '' }}
                                   value="{{ old('name.' . $loop->index, $brand ? $toldIn[$lang] ?? ($lang == $defaultLanguage ? $brand->getRawOriginal('name') : '') : '') }}">
                        </x-k.field>
                        <input type="hidden" name="lang[]" value="{{ $lang }}">
                    </div>
                @endforeach
            </div>
        </div>
        <x-k.field class="k-tree-fields__wide" :label="translate('text_in_place_of_the_logo')" for="image_alt_text" :help="translate('read_out_to_people_who_do_not_see_the_logo_and_shown_when_it_does_not_load')">
            <x-slot:beside><small class="k-optional">{{ translate('optional') }}</small></x-slot:beside>
            <input type="text" name="image_alt_text" id="image_alt_text" class="form-control" dir="auto" value="{{ old('image_alt_text', $brand['image_alt_text'] ?? '') }}">
        </x-k.field>
        <x-k.line class="k-tree-fields__wide" kind="switch" :label="translate('seen_in_the_shop')" for="brand-status" :hint="translate('a_brand_that_is_off_is_hidden_from_the_website_and_the_app')">
            <input type="hidden" name="status" value="0">
            <label class="switcher" for="brand-status">
                <input type="checkbox" class="switcher_input" value="1" id="brand-status" name="status" {{ old('status', $brand['status'] ?? 1) == 1 ? 'checked' : '' }}>
                <span class="switcher_control"></span>
            </label>
        </x-k.line>
    </div>
</x-k.part>

<x-k.part :title="translate('its_logo')" :lead="translate('the_logo_stands_on_the_plate_in_the_middle_leave_some_air_around_it')">
    <div class="k-part__fields k-tree-fields k-tree-fields--logos">
        <x-k.field :label="translate('Brand_image')" for="brand-image" required>
            <x-k.drop shape="2/1" fit="contain" :src="$picture" for="brand-image">
                <input type="file" data-picture="brand_logo" name="image" id="brand-image" class="upload-file__input single_file_input" data-max-size="{{ getFileUploadMaxSize() }}" data-k-counts
                       data-required-msg="{{ translate('Brand_image_is_required') }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" {{ $brand ? '' : 'required' }}>
            </x-k.drop>
            <x-media-guide for="brand_logo" />
        </x-k.field>
        @include('admin-views.partials._mobile-image-field', [
            'picture' => 'brand_logo_phone', 'storedImage' => $brand['mobile_image'] ?? null, 'previewUrl' => $brand ? getStorageImages(path: $brand->mobile_image_full_url, type: 'backend-brand') : null,
            'inputId' => 'brand-mobile-image', 'hint' => translate('shown_by_the_mobile_apps_wherever_this_brand_appears'), 'fit' => 'contain', 'shape' => '2/1',
        ])
    </div>
</x-k.part>

<x-k.part :title="translate('its_own_page')" :lead="translate('customers_open_it_from_the_logo_of_the_brand')">
    <div class="k-part__fields k-tree-fields">
        <div class="k-tree-fields__wide">@include('admin-views.partials._page-banner-field', ['currentBanner' => $brand ? app(\App\Services\EntityPageBannerService::class)->ofTheForm('brand', (int) $brand['id']) : null])</div>
    </div>
</x-k.part>

<details class="k-later" @if ($brand) open @endif>
    <summary><span>{{ translate('the_search_engines') }}</span><small class="k-optional">{{ translate('optional') }}</small><x-k.icon name="chevron-down" :size="18" /></summary>
    <div class="k-tree-fields">@include('admin-views.category.partials._found', ['address' => 'brand', 'about' => 'brand', 'seo' => $brand?->seo, 'is' => $brand])</div>
</details>
