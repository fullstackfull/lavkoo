{{-- What it costs and how much of it there is. --}}
@php
    use App\Services\Catalog\CostOfTheGoods;
    use App\Services\Catalog\LeastMargin;
    use App\Services\Catalog\ProductFormPrefill;
    use App\Services\Catalog\ProductShelf;

    $product ??= null;
    // The gallery's "use this product info" submits this form as a new product, for which a country is chosen, so a figure filled in from the source would cross a border: see
    // ProductFormPrefill. Nothing changes while countries are not tracked.
    $prefill = app(ProductFormPrefill::class);
    $sign = getCurrencySymbol(currencyCode: getCurrencyCode());
    $costs = app(CostOfTheGoods::class);
    $isCopy = (bool) request(ProductFormPrefill::FROM_THE_GALLERY);
    $showsCost = $costs->isOnThePageOf(product: $isCopy ? null : $product);
    $cost = $isCopy ? '' : $costs->forThePage(product: $product);
    $leastPrice = $showsCost && $cost !== '' ? app(LeastMargin::class)->leastPriceOf(product: $product) : null;
    $isFlat = ($product['discount_type'] ?? 'flat') === 'flat';
@endphp
<x-k.part class="price_wrapper" :title="translate('price_and_stock')">
    <x-slot:beside><x-k.writes class="price_others_auto_fill" id="price_others_auto_fill" :asks="route('admin.product.price-others-auto-fill')" /></x-slot:beside>
    <div class="outline-wrapper"><div class="bg-animate k-making__fields">
        <div class="k-fields k-costs">
            <x-k.field :label="translate('Unit_Price')" for="unit_price" required
                       :help="translate('set_the_selling_price_for_each_unit_of_this_product._This_Unit_Price_section_would_not_be_applied_if_you_set_a_variation_wise_price')">
                <div class="k-unit">
                    <input type="number" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}" placeholder="0" name="unit_price" id="unit_price" inputmode="decimal"
                           data-required-msg="{{ translate('unit_price_is_required') }}" value="{{ $product ? $prefill->amount($product->unit_price) : old('unit_price') }}" class="form-control k-costs__price" required>
                    <span class="k-unit__of" data-k-sign>{{ $sign }}</span>
                </div>
            </x-k.field>
            <x-k.field :label="translate('discount')" for="discount" required :help="translate('add_the_discount_amount_in_percentage_or_a_fixed_value_here')">
                <x-slot:beside>
                    <x-k.choose for="product-discount-type" look="words" :label="translate('discount_type')">
                        <x-k.choice value="flat">{{ translate('flat') }}</x-k.choice>
                        <x-k.choice value="percent">{{ translate('percent') }}</x-k.choice>
                    </x-k.choose>
                    <div class="select-wrapper">
                        <select class="form-select product-discount-type" name="discount_type" id="product-discount-type">
                            <option value="flat" @selected($isFlat)>{{ translate('flat') }}</option>
                            <option value="percent" @selected(!$isFlat)>{{ translate('percent') }}</option>
                        </select>
                    </div>
                </x-slot:beside>
                <div class="k-unit">
                    <input type="number" min="0" step="{{ $product ? 'any' : smallestUnitOfTheDefaultCurrency() }}" placeholder="{{ translate('ex: 5') }}" name="discount" id="discount" inputmode="decimal"
                           value="{{ $product ? ($isFlat ? $prefill->amount($product->discount) : $prefill->figure($product->discount)) : 0 }}"
                           data-required-msg="{{ translate('discount_is_required') }}" class="form-control" required>
                    <span class="k-unit__of discount-amount-symbol" data-percent="%" data-currency="{{ $sign }}">{{ $isFlat ? $sign : '%' }}</span>
                </div>
            </x-k.field>
            @if ($productWiseTax)
                <x-k.field class="is-whole" :label="translate('Select_Vat/Tax_Rate')" for="tax-ids" required>
                    <select class="custom-select multiple-select2 multiple-select-tax-input" name="tax_ids[]" id="tax-ids" multiple="multiple" data-placeholder="{{ translate('Type_&_Select_Vat/Tax_Rate') }}">
                        <option value="all">{{ translate('All') }}</option>
                        @foreach ($taxVats as $taxVat)
                            <option value="{{ $taxVat->id }}" @selected(in_array($taxVat->id, $taxVatIds ?? []))>{{ $taxVat->name }} ({{ percentInFigures(figure: $taxVat->tax_rate) }})</option>
                        @endforeach
                    </select>
                </x-k.field>
            @endif
        </div>

        @if ($showsCost)
            <div class="k-fields">
                <x-k.field :label="translate('one_costs')" for="cost_of_one" :help="translate('what_you_pay_for_one_piece_it_follows_the_goods_you_receive_and_customers_never_see_it')"
                           :hint="$leastPrice === null ? null : strtr(translate('to_keep_your_margin_sell_it_from_:price'), [':price' => productMoney(product: $product, amount: $leastPrice)])">
                    <input type="hidden" name="opened_cost_of_one" value="{{ $cost }}">
                    <div class="k-unit">
                        <input type="number" min="0" step="any" name="cost_of_one" id="cost_of_one" inputmode="decimal" value="{{ $cost }}" placeholder="{{ translate('not_said') }}" class="form-control">
                        <span class="k-unit__of" data-k-sign>{{ $sign }}</span>
                    </div>
                </x-k.field>
            </div>
        @endif

        <div class="k-fields k-costs__stock">
            <x-k.field class="show-for-physical-product" id="quantity" :label="translate('quantity_in_stock')" for="current_stock" required :help="translate('add_the_Stock_Quantity_of_this_product_that_will_be_visible_to_customers')">
                <input type="number" min="0" step="1" value="{{ $product ? $prefill->figure($product->current_stock) : 0 }}" placeholder="{{ translate('quantity') }}" name="current_stock" id="current_stock" inputmode="numeric"
                       data-required-msg="{{ translate('current_stock_is_required') }}" class="form-control only-number-input" required>
                <span class="k-field__hint k-costs__summed">{{ translate('it_is_the_sum_of_the_sizes_and_colours_below') }}</span>
            </x-k.field>
            <x-k.field class="show-for-physical-product" :label="translate('unit')" for="unit" required>
                <select class="form-select" name="unit" id="unit">
                    @foreach (units() as $unit)
                        <option value="{{ $unit }}" @selected(($product->unit ?? old('unit')) == $unit)>{{ translateIfKnown($unit) }}</option>
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('least_per_order')" for="minimum_order_qty" required
                       :help="translate('set_the_minimum_order_quantity_that_customers_must_choose._Otherwise,_the_checkout_process_would_not_start')">
                <input type="number" min="1" step="1" value="{{ $product->minimum_order_qty ?? 1 }}" placeholder="1" name="minimum_order_qty" id="minimum_order_qty" inputmode="numeric"
                       data-required-msg="{{ translate('minimum_order_quantity_is_required') }}" class="form-control only-number-input" required>
            </x-k.field>
            <x-k.field class="show-for-physical-product" :label="translate('tell_me_when_there_are_left')" for="low_stock_at" :hint="translate('empty_means_the_number_of_the_shop')">
                <input type="number" min="0" step="1" value="{{ old('low_stock_at', $product?->low_stock_at) }}" placeholder="{{ ProductShelf::limitOf(product: null) }}" name="low_stock_at" id="low_stock_at" inputmode="numeric" class="form-control only-number-input">
            </x-k.field>
        </div>

        <div class="k-fields">
            <x-k.field :label="translate('product_SKU')" for="generate-sku-code" required :help="translate('create_a_unique_product_code_by_clicking_on_the_Generate_Code_button')">
                <div class="k-joined">
                    <input type="text" minlength="6" id="generate-sku-code" name="code" class="form-control" dir="ltr" value="{{ $product ? (request('product-gallery') ? ' ' : $product->code) : old('code') }}"
                           data-required-msg="{{ translate('sku_code_is_required') }}" placeholder="YU62TN" required>
                    <button type="button" class="k-round action-onclick-generate-number" data-input="#generate-sku-code" aria-label="{{ translate('generate_code') }}" data-k-tip="{{ translate('generate_code') }}"><x-k.icon name="refresh" :size="17" /></button>
                </div>
            </x-k.field>
            <x-k.field :label="translate('product_barcode')" for="barcode" :help="translate('the_barcode_printed_on_the_product_box_EAN_or_UPC_leave_it_empty_to_print_the_SKU')">
                <input type="text" name="barcode" id="barcode" class="form-control" dir="ltr" maxlength="64" placeholder="6291234567890"
                       value="{{ $product ? (request('product-gallery') ? '' : old('barcode', $product->barcode)) : old('barcode') }}">
            </x-k.field>
        </div>
    </div></div>
</x-k.part>
