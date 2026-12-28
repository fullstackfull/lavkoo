@use('App\Services\Fulfillment\Support\HtmlSanitizer')
{{-- What the product is: its kind, its name and text in every language, where it stands in the shop, and the words it is found by. --}}
@php
    $product ??= null;
    $isDigital = $product?->product_type === 'digital';
@endphp
<x-k.part class="general_wrapper" :title="translate('what_it_is')">
    <x-slot:beside><x-k.writes class="general_setup_auto_fill" id="general_setup_auto_fill" :asks="route('admin.product.general-setup-auto-fill')" /></x-slot:beside>
    <div class="outline-wrapper"><div class="bg-animate k-making__fields">
        <x-k.field :label="translate('product_type')" for="product_type">
            <x-k.choose for="product_type" :label="translate('product_type')">
                <x-k.choice value="physical" scene="parcel" :more="translate('a_thing_that_is_packed_and_sent')">{{ translate('physical') }}</x-k.choice>
                @if($digitalProductSetting)
                    <x-k.choice value="digital" scene="ticket" :more="translate('a_file_that_is_downloaded_after_paying')">{{ translate('digital') }}</x-k.choice>
                @endif
            </x-k.choose>
            <div class="select-wrapper">
                <select name="product_type" id="product_type" class="form-select" data-required-msg="{{ translate('product_type_is_required') }}" required>
                    <option value="physical" @selected(!$isDigital)>{{ translate('physical') }}</option>
                    @if($digitalProductSetting)
                        <option value="digital" @selected($isDigital)>{{ translate('digital') }}</option>
                    @endif
                </select>
            </div>
        </x-k.field>

        <div class="k-written">
            <x-k.languages>
                @foreach ($languages as $lang)
                    <a class="nav-link {{ $lang == $defaultLanguage ? 'active' : '' }}" id="{{ getLanguageCode($lang) }}-link" data-bs-toggle="pill" href="#{{ getLanguageCode($lang) }}-form"
                       role="tab" aria-controls="{{ getLanguageCode($lang) }}-form" aria-selected="{{ $lang == $defaultLanguage ? 'true' : 'false' }}">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</a>
                @endforeach
            </x-k.languages>
            <div class="tab-content">
                @foreach ($languages as $language)
                    @php
                        $code = getLanguageCode($language);
                        $written = $product?->translations->where('locale', $language)->pluck('value', 'key');
                        $name = $product ? ($written['name'] ?? $product['name']) : '';
                        $details = $product ? ($written['description'] ?? $product['details']) : '';
                        $isTheFirst = $language == $defaultLanguage;
                    @endphp
                    <div class="tab-pane fade k-making__fields {{ $isTheFirst ? 'show active' : '' }}" id="{{ $code }}-form" role="tabpanel" aria-labelledby="{{ $code }}-link">
                        <x-k.field :label="translate('Product_Name')" :for="$code . '_name'" :required="$isTheFirst">
                            <x-slot:beside><x-k.writes class="auto_fill_title" id="title-{{ $code }}-action-btn" :asks="route('admin.product.title-auto-fill')" :lang="$code" :item="['title' => $name]" /></x-slot:beside>
                            <div class="outline-wrapper" id="title-container-{{ $code }}">
                                <input type="text" {{ $isTheFirst ? 'required' : '' }} name="name[]" id="{{ $code }}_name" value="{{ $name }}" dir="auto"
                                       data-required-msg="{{ translate('name_field_is_required') }}"
                                       class="form-control k-written__name {{ $isTheFirst ? 'product-title-default-language' : '' }}"
                                       placeholder="{{ translate('ex') }}: {{ translate('new_Product') }}">
                            </div>
                        </x-k.field>
                        <input type="hidden" name="lang[]" value="{{ $language }}">
                        <x-k.field :label="translate('description')" :for="$code . '_description'" :required="$isTheFirst">
                            <x-slot:beside><x-k.writes class="auto_fill_description" id="description-{{ $code }}-action-btn" :asks="route('admin.product.description-auto-fill')" :lang="$code" :item="['description' => $details]" /></x-slot:beside>
                            <div class="outline-wrapper" id="editor-container-{{ $code }}">
                                <div id="description-{{ $code }}-editor" class="quill-editor editor-min-h-80">{!! HtmlSanitizer::ofAnEditor($details) !!}</div>
                                <textarea name="description[]" id="description-{{ $code }}" class="{{ $isTheFirst ? 'product-description-default-language' : '' }}"
                                          data-required-msg="{{ translate('Description_field_is_required') }}" {{ $product ? 'required' : '' }}>{{ HtmlSanitizer::ofAnEditor($details) }}</textarea>
                            </div>
                        </x-k.field>
                    </div>
                @endforeach
            </div>
        </div>

        <fieldset class="k-path">
            <legend>{{ translate('where_it_stands_in_the_shop') }}</legend>
            <x-k.field :label="translate('category')" for="category_id" required>
                <select class="custom-select action-get-request-onchange" name="category_id" id="category_id"
                        data-url-prefix="{{ url('/admin/products/get-categories?parent_id=') }}" data-element-id="sub-category-select" data-element-type="select"
                        data-placeholder="{{ translate('choose') }}" data-required-msg="{{ translate('Category_field_is_required') }}" required>
                    <option value="" @selected(!$product) disabled>{{ translate('choose') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category['id'] }}" @selected($product && $category->id == $product['category_id'])>{{ $category['defaultName'] }}</option>
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('sub_Category')" for="sub-category-select">
                <select class="custom-select action-get-request-onchange" name="sub_category_id" id="sub-category-select" data-id="{{ $product['sub_category_id'] ?? '' }}"
                        data-url-prefix="{{ url('/admin/products/get-categories?parent_id=') }}" data-element-id="sub-sub-category-select" data-element-type="select"
                        data-placeholder="{{ translate('choose') }}">
                    <option value="" selected disabled>{{ translate('choose') }}</option>
                </select>
            </x-k.field>
            <x-k.field :label="translate('sub_Sub_Category')" for="sub-sub-category-select">
                <select class="custom-select" name="sub_sub_category_id" id="sub-sub-category-select" data-id="{{ $product['sub_sub_category_id'] ?? '' }}"
                        data-placeholder="{{ translate('choose') }}">
                    <option value="" selected disabled>{{ translate('choose') }}</option>
                </select>
            </x-k.field>
        </fieldset>

        <div class="k-fields">
            @if($brandSetting)
                <x-k.field class="show-for-physical-product" :label="translate('brand')" for="brand_id">
                    <select class="custom-select" name="brand_id" id="brand_id">
                        <option value="" @selected(!$product?->brand_id) disabled>{{ translate('choose') }}</option>
                        <option value="">{{ translate('No_Brand') }}</option>
                        @foreach ($brands as $brand)
                            <option value="{{ $brand['id'] }}" @selected($product && $brand['id'] == $product->brand_id)>{{ $brand['defaultName'] }}</option>
                        @endforeach
                    </select>
                </x-k.field>
            @endif
            <x-k.field class="show-for-digital-product" :label="translate('who_made_it')" for="mySelect">
                <select class="custom-select tags" name="authors[]" multiple="multiple" id="mySelect" data-placeholder="{{ translate('type_a_name_and_press_enter') }}">
                    @foreach($digitalProductAuthors as $authors)
                        <option value="{{ $authors['name'] }}" @selected(in_array($authors['id'], $productAuthorIds ?? []))>{{ $authors['name'] }}</option>
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field class="show-for-digital-product" :label="translate('Publishing_House')" for="publishing-house">
                <select class="custom-select tags" name="publishing_house[]" id="publishing-house" multiple="multiple" data-placeholder="{{ translate('type_a_name_and_press_enter') }}">
                    @foreach($publishingHouseList as $publishingHouse)
                        <option value="{{ $publishingHouse['name'] }}" @selected(in_array($publishingHouse['id'], $productPublishingHouseIds ?? []))>{{ $publishingHouse['name'] }}</option>
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field class="is-whole" :label="translate('Search_Tags')" for="tags" :help="translate('add_the_product_search_tag_for_this_product_that_customers_can_use_to_search_quickly')">
                <input type="text" class="form-control" name="tags" id="tags" placeholder="{{ translate('type_a_word_and_press_enter') }}" data-role="tagsinput" value="{{ $product?->tags->pluck('tag')->implode(',') }}">
            </x-k.field>
        </div>
    </div></div>
</x-k.part>
