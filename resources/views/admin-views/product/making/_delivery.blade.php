{{-- What bringing it costs, and who packs and sends it. --}}
@php
    use App\Services\Catalog\ProductFormPrefill;

    $product ??= null;
    $prefill = app(ProductFormPrefill::class);
@endphp
<x-k.part class="show-for-physical-product" :title="translate('shipping_and_delivery')">
    <div class="k-making__fields">
        <div>
            <x-k.line id="shipping_cost" :label="translate('Shipping_Cost')" for="shipping_cost_input" required
                      :hint="translate('set_the_shipping_cost_for_this_product_here._Shipping_cost_will_only_be_applicable_if_product-wise_shipping_is_enabled.')">
                <div class="k-unit">
                    <input type="number" min="0" step="{{ $product ? 'any' : smallestUnitOfTheDefaultCurrency() }}" value="{{ $product ? $prefill->amount($product->shipping_cost) : 0 }}" name="shipping_cost" id="shipping_cost_input"
                           inputmode="decimal" placeholder="0" data-required-msg="{{ translate('shipping_cost_is_required') }}" class="form-control" required>
                    <span class="k-unit__of" data-k-sign>{{ getCurrencySymbol(currencyCode: getCurrencyCode()) }}</span>
                </div>
            </x-k.line>
            <x-k.line id="shipping_cost_multi" kind="switch" :label="translate('shipping_cost_multiply_with_quantity')" for="is_shipping_cost_multil" :hint="translate('if_enabled,_the_shipping_charge_will_increase_with_the_product_quantity')">
                <label class="switcher"><input type="checkbox" class="switcher_input" name="multiply_qty" id="is_shipping_cost_multil" @checked(($product['multiply_qty'] ?? 0) == 1)><span class="switcher_control"></span></label>
            </x-k.line>
        </div>
        @include('admin-views.partials._fulfillment-provider', ['product' => $product])
    </div>
</x-k.part>
