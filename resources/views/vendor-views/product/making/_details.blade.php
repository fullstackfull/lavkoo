{{-- What the shop itself has to know: its codes, how it is counted, the tax on it, and what bringing it costs. --}}
@php
    use App\Services\Catalog\ProductFormPrefill;
    use App\Services\Catalog\ProductShelf;

    $product ??= null;
    $prefill = $product ? ProductFormPrefill::ofASellersForm(source: $product) : null;
@endphp
<x-k.part class="price_wrapper" :title="translate('codes_counting_and_delivery')">
    <x-slot:beside><x-k.writes class="price_others_auto_fill" id="price_others_auto_fill" :asks="route('vendor.product.price-others-auto-fill')" /></x-slot:beside>
    <div class="outline-wrapper"><div class="bg-animate k-making__fields">
        <div class="k-fields">
            <x-k.field :label="translate('product_SKU')" for="generate_number" required :help="translate('create_a_unique_product_code_by_clicking_on_the_Generate_Code_button')">
                <div class="k-joined">
                    <input type="text" minlength="6" id="generate_number" name="code" class="form-control" dir="ltr" placeholder="YU62TN" required data-required-msg="{{ translate('sku_is_required') }}"
                           value="{{ $product ? (request('product-gallery') ? ' ' : $product->code) : old('code') }}">
                    <button type="button" class="k-round action-onclick-generate-number" data-input="#generate_number" aria-label="{{ translate('generate_code') }}" data-k-tip="{{ translate('generate_code') }}"><x-k.icon name="refresh" :size="17" /></button>
                </div>
            </x-k.field>
            <x-k.field :label="translate('product_barcode')" for="barcode" :help="translate('the_barcode_printed_on_the_product_box_EAN_or_UPC_leave_it_empty_to_print_the_SKU')">
                <input type="text" name="barcode" id="barcode" class="form-control" dir="ltr" maxlength="64" placeholder="6291234567890"
                       value="{{ $product ? (request('product-gallery') ? '' : old('barcode', $product->barcode)) : old('barcode') }}">
            </x-k.field>
            <x-k.field class="physical_product_show" :label="translate('Unit')" for="unit" required>
                <select class="custom-select" name="unit" id="unit" data-placeholder="{{ translate('choose') }}">
                    @foreach (units() as $unit)
                        <option value="{{ $unit }}" @selected(($product->unit ?? old('unit')) == $unit)>{{ translateIfKnown($unit) }}</option>
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('least_per_order')" for="minimum_order_qty" required :help="translate('set_the_minimum_order_quantity_that_customers_must_choose._Otherwise,_the_checkout_process_would_not_start')">
                <input type="number" min="1" step="1" value="{{ $product->minimum_order_qty ?? 1 }}" placeholder="1" name="minimum_order_qty" id="minimum_order_qty" inputmode="numeric"
                       data-required-msg="{{ translate('minimum_order_qty_is_required') }}" class="form-control only-number-input" required>
            </x-k.field>
            <x-k.field class="physical_product_show" :label="translate('tell_me_when_there_are_left')" for="low_stock_at" :hint="translate('empty_means_the_number_of_the_shop')">
                <input type="number" min="0" step="1" value="{{ old('low_stock_at', $product?->low_stock_at) }}" placeholder="{{ ProductShelf::limitOfTheShop(shopsOwn: auth('seller')->user()->stock_limit) }}" name="low_stock_at" id="low_stock_at" inputmode="numeric" class="form-control only-number-input">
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
        <div class="physical_product_show">
            <x-k.line :label="translate('Shipping_Cost')" for="shipping_cost" required :hint="translate('set_the_shipping_cost_for_this_product_here._Shipping_cost_will_only_be_applicable_if_product-wise_shipping_is_enabled.')">
                <div class="k-unit">
                    <input type="number" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}" value="{{ $prefill?->amount($product->shipping_cost) ?? 0 }}" name="shipping_cost" id="shipping_cost" inputmode="decimal" placeholder="0" class="form-control" required>
                    <span class="k-unit__of" data-k-sign>{{ getCurrencySymbol(currencyCode: getCurrencyCode()) }}</span>
                </div>
            </x-k.line>
            <x-k.line id="shipping_cost_multi" kind="switch" :label="translate('shipping_cost_multiply_with_quantity')" for="is_shipping_cost_multil" :hint="translate('if_enabled,_the_shipping_charge_will_increase_with_the_product_quantity')">
                <label class="switcher"><input type="checkbox" class="switcher_input" name="multiply_qty" id="is_shipping_cost_multil" @checked(($product['multiply_qty'] ?? 0) == 1)><span class="switcher_control"></span></label>
            </x-k.line>
        </div>
    </div></div>
</x-k.part>
