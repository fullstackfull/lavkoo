{{-- Everything a category is asked for, the same for a new one and for one that is changed. Pass $height (0 main, 1 sub, 2 third), $category (null for a new one), $languages, $defaultLanguage,
     for a main one $categoryWiseTax and $taxVats, and for the lower heights $parentCategories. --}}
@php
    $category ??= null;
    $called = ['category_Name', 'sub_category_Name', 'sub_sub_category_Name'][$height];
    $isNamed = ['category_name_is_required', 'sub_category_name_is_required', 'sub_sub_category_name_is_required'][$height];
    $example = [['Skin care', 'العناية بالبشرة'], ['Serum', 'سيروم'], ['Vitamin C', 'فيتامين سي']][$height];
    $toldIn = $category ? $category['translations']->where('key', 'name')->pluck('value', 'locale') : collect();
    $seo = $category?->seo;
    $priority = old('priority', $category['priority'] ?? null);
    $parent = old('parent_id', $category['parent_id'] ?? null);
    $picture = $category ? getStorageImages(path: $category->icon_full_url, type: 'backend-category') : '';
    $keptTaxes = old('tax_ids', $height === 0 && $category ? $category->taxVats->pluck('tax_id')->all() : []);
@endphp
<input type="hidden" name="position" value="{{ $height }}">
@if ($category)<input type="hidden" name="id" value="{{ $category['id'] }}">@endif

<x-k.part :title="translate('the_name_and_its_place')">
    <div class="k-part__fields k-tree-fields">
        <div class="k-tree-fields__wide">
            <x-k.languages class="lang_tab" :label="translate('the_text_in')">
                @foreach ($languages as $lang)
                    <a data-bs-toggle="pill" data-bs-target="#{{ $lang }}-form" role="tab" class="nav-link {{ $lang == $defaultLanguage ? 'active' : '' }}" id="{{ $lang }}-link">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
                @endforeach
            </x-k.languages>
            <div class="tab-content">
                @foreach ($languages as $lang)
                    <div class="tab-pane fade {{ $lang == $defaultLanguage ? 'show active' : '' }}" id="{{ $lang }}-form" aria-labelledby="{{ $lang }}-link" role="tabpanel">
                        <x-k.field :label="translate($called)" :for="$lang . '-name'" :required="$lang == $defaultLanguage">
                            <x-slot:beside><x-k.room most="50" /></x-slot:beside>
                            <input type="text" name="name[]" id="{{ $lang }}-name" class="form-control k-says-the-name" data-maxlength="50" dir="auto" data-required-msg="{{ translate($isNamed) }}"
                                   placeholder="{{ translate('ex') }}: {{ $example[$lang === 'ar' || $lang === 'sa' ? 1 : 0] }}" {{ $lang == $defaultLanguage ? 'required' : '' }}
                                   value="{{ old('name.' . $loop->index, $lang == $defaultLanguage ? ($category['name'] ?? '') : ($toldIn[$lang] ?? '')) }}">
                        </x-k.field>
                    </div>
                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                @endforeach
            </div>
        </div>

        @if ($height === 1)
            <x-k.field :label="translate('main_Category')" for="parent_id" required :help="translate('select_the_main_category_under_which_this_item_will_be_listed.')">
                <select class="custom-select form-control" name="parent_id" id="parent_id" data-placeholder="{{ translate('Select') }}" data-required-msg="{{ translate('main_category_is_required') }}" required>
                    <option value=""></option>
                    @foreach ($parentCategories as $parentCategory)
                        <option value="{{ $parentCategory['id'] }}" {{ $parentCategory['id'] == $parent ? 'selected' : '' }}>{{ $parentCategory['defaultname'] }}</option>
                    @endforeach
                </select>
            </x-k.field>
        @elseif ($height === 2 && !$category)
            <x-k.field :label="translate('main_Category')" for="main-category" required>
                <div class="select-wrapper">
                    <select class="form-select" id="main-category" data-k-branches="{{ route('admin.sub-sub-category.getSubCategory') }}" data-required-msg="{{ translate('main_category_is_required') }}" required>
                        <option value="" disabled {{ ($under ?? null) ? '' : 'selected' }}>{{ translate('Select_Main_Category') }}</option>
                        @foreach ($parentCategories as $parentCategory)
                            <option value="{{ $parentCategory['id'] }}" {{ $parentCategory['id'] === ($under['parent_id'] ?? null) ? 'selected' : '' }}>{{ $parentCategory['defaultname'] }}</option>
                        @endforeach
                    </select>
                </div>
            </x-k.field>
            <x-k.field :label="translate('the_sub_category_above_it')" for="parent_id" required>
                <div class="select-wrapper">
                    <select name="parent_id" id="parent_id" class="form-select" data-required-msg="{{ translate('choose_the_sub_category_it_belongs_to') }}" required>
                        <option value="" disabled {{ ($under ?? null) ? '' : 'selected' }}>{{ translate('Select_Sub_Category_First') }}</option>
                        @if ($under ?? null)<option value="{{ $under['id'] }}" selected>{{ $under['defaultname'] }}</option>@endif
                    </select>
                </div>
            </x-k.field>
        @elseif ($height === 2)
            <input type="hidden" name="parent_id" value="{{ $category['parent_id'] }}">
        @endif

        <x-k.field class="k-tree-fields__wide" :label="translate('priority')" for="priority" required :help="translate('the_lowest_number_will_get_the_highest_priority')" :hint="translate('zero_stands_first_ten_stands_last')">
            <x-k.choose class="k-ranks" for="priority" look="words" :label="translate('priority')">
                @for ($index = 0; $index <= 10; $index++)<x-k.choice :value="$index">{{ $index }}</x-k.choice> @endfor
            </x-k.choose>
            <select class="form-select" name="priority" id="priority" data-required-msg="{{ translate('Priority_is_required') }}" required>
                <option value=""></option>
                @for ($index = 0; $index <= 10; $index++)<option value="{{ $index }}" {{ $priority !== null && (int) $priority === $index ? 'selected' : '' }}>{{ $index }}</option>@endfor
            </select>
        </x-k.field>
    </div>
</x-k.part>

<x-k.part :title="translate('its_picture')" :lead="translate($height === 0 ? 'the_picture_stands_in_the_menu_on_the_home_page_and_in_the_app' : 'optional_shown_in_the_sub_category_strip_on_the_storefront')">
    <div class="k-part__fields k-tree-fields">
        <x-k.field :label="translate($height === 0 ? 'category_Logo' : 'category_icon')" for="category-image" :required="$height === 0">
            @if ($height > 0)<x-slot:beside><small class="k-optional">{{ translate('optional') }}</small></x-slot:beside> @endif
            <x-k.drop :src="$picture" for="category-image">
                <input type="file" data-picture="category" name="image" id="category-image" class="upload-file__input single_file_input" data-max-size="{{ getFileUploadMaxSize() }}" data-k-counts
                       @if ($height === 0) data-required-msg="{{ translate('category_Logo_is_required') }}" {{ $category ? '' : 'required' }} @endif accept="{{ getFileUploadFormats(skip: '.svg,.gif') }},image/*">
            </x-k.drop>
            <x-media-guide for="category" />
        </x-k.field>
        @include('admin-views.partials._mobile-image-field', [
            'picture' => 'category_phone', 'storedImage' => $category['mobile_icon'] ?? null, 'previewUrl' => $category ? getStorageImages(path: $category->mobile_icon_full_url, type: 'backend-category') : null,
            'inputId' => 'category-mobile-image', 'hint' => translate('shown_by_the_mobile_apps_wherever_this_category_appears'),
        ])
    </div>
</x-k.part>

@if ($height === 0)
    <x-k.part :title="translate('where_it_is_seen')">
        <x-k.line kind="switch" :label="translate('seen_on_the_home_page')" for="home-status" :hint="translate('turn_on_to_show_this_category_as_a_home_category,_or_turn_off_to_hide_it.')">
            <input type="hidden" name="home_status" value="0">
            <label class="switcher" for="home-status">
                <input type="checkbox" class="switcher_input" value="1" id="home-status" name="home_status" {{ old('home_status', $category['home_status'] ?? 1) == 1 ? 'checked' : '' }}>
                <span class="switcher_control"></span>
            </label>
        </x-k.line>
        @if ($categoryWiseTax)
            <x-k.line kind="whole" :label="translate('tax_of_its_products')" for="tax-ids-for-category" required>
                <div data-k-markets class="k-taxes">
                    <select id="tax-ids-for-category" name="tax_ids[]" multiple data-required-msg="{{ translate('Please_add_your_category_tax') }}">
                        @foreach ($taxVats as $taxVat)
                            <option value="{{ $taxVat->id }}" {{ in_array($taxVat->id, $keptTaxes) ? 'selected' : '' }}>{{ $taxVat->name }} ({{ $taxVat->tax_rate }}%)</option>
                        @endforeach
                    </select>
                </div>
            </x-k.line>
        @endif
    </x-k.part>
@endif

<details class="k-later" @if ($category) open @endif>
    <summary><span>{{ translate('its_own_page_and_the_search_engines') }}</span><small class="k-optional">{{ translate('optional') }}</small><x-k.icon name="chevron-down" :size="18" /></summary>
    <div class="k-tree-fields">
        <div class="k-tree-fields__wide">@include('admin-views.partials._page-banner-field', ['currentBanner' => $category ? app(\App\Services\EntityPageBannerService::class)->ofTheForm('category', (int) $category['id']) : null])</div>
        @include('admin-views.category.partials._found', ['address' => 'category', 'about' => 'category', 'seo' => $seo])
    </div>
</details>
