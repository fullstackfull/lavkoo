{{-- The card of the product as it hangs in the shop. Its picture, its name, its price and what is left of it are written on the card itself. --}}
@php
    use App\Services\Catalog\PriceAsItIsMet;
    use App\Services\Catalog\ProductFormPrefill;
    use App\Services\Catalog\ProductShelf;

    $product ??= null;
    // The gallery's "use this product info" submits this form as a new product of the market the shop works in, so a figure of a product of another market is not carried into it: see
    // ProductFormPrefill. An edit, and a copy inside one market, are pre-filled as they always were.
    $prefill = $product ? ProductFormPrefill::ofASellersForm(source: $product) : null;
    $sign = getCurrencySymbol(currencyCode: getCurrencyCode());
    $isFlat = ($product['discount_type'] ?? 'flat') === 'flat';
    $price = $prefill?->amount($product->unit_price) ?? old('unit_price');
    $discount = $product ? ($isFlat ? $prefill->amount($product->discount) : $prefill->figure($product->discount)) : 0;
    $met = PriceAsItIsMet::of(unitPrice: (float) $price, discount: (float) $discount, discountType: $isFlat ? 'flat' : 'percent');
    $limit = ProductShelf::limitOfTheShop(shopsOwn: auth('seller')->user()->stock_limit);
@endphp
<section class="k-own-card" data-k-own-card data-k-part="{{ translate('the_card_in_your_shop') }}" data-asks="{{ route('vendor.products.price-as-met') }}" data-limit="{{ $limit }}"
         data-full="{{ translate('in_stock') }}" data-low="{{ translate('Low_Stock') }}" data-gone="{{ translate('Out_of_Stock') }}" @if ($product && !request('product-gallery')) data-product="{{ $product->id }}" @endif>
    <header class="k-own-card__said">
        <h2>{{ translate('the_card_in_your_shop') }}</h2>
        <p>{{ translate('this_is_how_your_customers_see_it_write_on_it') }}</p>
    </header>
    <div class="k-own-card__sheet">
        <div class="k-own-card__photo k-field">
            <x-k.drop shape="1/1" :src="$product ? getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') : null" for="product-thumbnail">
                <input type="file" data-picture="product" name="image" id="product-thumbnail" class="upload-file__input single_file_input action-upload-color-image" aria-label="{{ translate('product_thumbnail') }}"
                       data-k-name="{{ translate('the_first_picture') }}" data-required-msg="{{ translate('the_card_needs_a_picture') }}"
                       accept="{{ getFileUploadFormats(skip: '.svg') }}" data-max-size="{{ getFileUploadMaxSize() }}" data-imgpreview="pre_img_viewer" data-k-counts>
            </x-k.drop>
            <span class="k-own-card__off" data-k-own-off @if ($met['off'] === null) hidden @endif><bdi dir="ltr">{{ $met['off'] }}</bdi></span>
            <span class="k-own-card__gone" data-k-own-gone hidden>{{ translate('sold_out') }}</span>
        </div>
        @foreach ($languages as $language)
            @php
                $code = getLanguageCode($language);
                $isTheFirst = $language == $defaultLanguage;
                $name = $product ? ($product->translations->where('locale', $language)->firstWhere('key', 'name')->value ?? $product['name']) : '';
            @endphp
            <div class="{{ $isTheFirst ? '' : 'd-none' }} form-system-language-form {{ $code }}-form">
                <x-k.field :label="translate('Product_Name')" :for="$code . '_name'" :required="$isTheFirst">
                    <x-slot:beside><x-k.writes class="auto_fill_title" id="title-{{ $code }}-action-btn" :asks="route('vendor.product.title-auto-fill')" :lang="$code" :item="['title' => $name]" /></x-slot:beside>
                    <div class="outline-wrapper" id="title-container-{{ $code }}">
                        <input type="text" {{ $isTheFirst ? 'required' : '' }} name="name[]" id="{{ $code }}_name" value="{{ $name }}" dir="auto" data-required-msg="{{ translate('name_is_required') }}"
                               class="form-control k-own-card__name {{ $isTheFirst ? 'product-title-default-language' : '' }}" placeholder="{{ translate('new_product') }}">
                    </div>
                </x-k.field>
                <input type="hidden" name="lang[]" value="{{ $language }}">
            </div>
        @endforeach

        <div class="k-own-card__price">
            <x-k.field :label="translate('unit_price')" for="unit_price" required :help="translate('set_the_selling_price_for_each_unit_of_this_product._This_Unit_Price_section_would_not_be_applied_if_you_set_a_variation_wise_price')">
                <div class="k-unit">
                    <input type="number" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}" placeholder="0" name="unit_price" id="unit_price" inputmode="decimal" value="{{ $price }}"
                           data-required-msg="{{ translate('unit_price_is_required') }}" class="form-control" required>
                    <span class="k-unit__of" data-k-sign>{{ $sign }}</span>
                </div>
            </x-k.field>
            <x-k.field :label="translate('discount')" for="discount">
                <x-slot:beside>
                    <x-k.choose for="discount_type" look="words" :label="translate('discount_type')">
                        <x-k.choice value="flat"><span data-k-sign>{{ $sign }}</span></x-k.choice>
                        <x-k.choice value="percent">%</x-k.choice>
                    </x-k.choose>
                    <div class="select-wrapper">
                        <select class="form-control" name="discount_type" id="discount_type">
                            <option value="flat" @selected($isFlat)>{{ translate('flat') }}</option>
                            <option value="percent" @selected(!$isFlat)>{{ translate('percent') }}</option>
                        </select>
                    </div>
                </x-slot:beside>
                <div class="k-unit">
                    <input type="number" min="0" step="{{ $isFlat ? smallestUnitOfTheDefaultCurrency() : 'any' }}" placeholder="{{ translate('ex: 5') }}" name="discount" id="discount" inputmode="decimal" value="{{ $discount }}" class="form-control" required>
                    <span class="k-unit__of discount_amount_symbol">{{ $isFlat ? $sign : '%' }}</span>
                </div>
            </x-k.field>
            <p class="k-own-card__met" data-k-own-price>
                <span>{{ translate('the_customer_pays') }}</span>
                <b data-k-price-now>{{ $met['price'] }}</b>
                <s data-k-price-before @if ($met['before'] === null) hidden @endif><bdi>{{ $met['before'] }}</bdi></s>
            </p>
        </div>

        <div class="k-own-card__left physical_product_show">
            <i data-k-bottle="drop" data-k-level="0" data-k-state="gone" aria-hidden="true"></i>
            <x-k.field id="quantity" :label="translate('quantity_in_stock')" for="current_stock" required :help="translate('add_the_Stock_Quantity_of_this_product_that_will_be_visible_to_customers')">
                <input type="number" min="0" step="1" value="{{ $product ? $prefill->figure($product->current_stock) : 0 }}" placeholder="{{ translate('quantity') }}" name="current_stock" id="current_stock" inputmode="numeric" class="form-control only-number-input" required>
                <span class="k-field__hint k-costs__summed">{{ translate('it_is_the_sum_of_the_sizes_and_colours_below') }}</span>
                <span class="k-own-card__state"><b data-k-own-state></b> <span>{{ translate('low_from') }} <bdi>{{ $limit }}</bdi></span></span>
            </x-k.field>
        </div>
    </div>
    <x-media-guide for="product" />
</section>
