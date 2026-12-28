{{-- "Frequently bought together" picker for the product form.

     Products are searched by name against the admin picker endpoint and kept as an ordered list of
     ids in one hidden input (areas/making.js), so the form posts a single value and the storefront
     shows the companions in exactly the order they were picked. Leaving it empty is a valid answer: the
     storefront then falls back to what customers actually buy together. --}}
@php($selectedBoughtTogether = old('bought_together_ids', $boughtTogetherIds ?? ''))
<div class="k-field k-together" data-k-together data-url-options="{{ route('admin.products.picker-options') }}" data-url-labels="{{ route('admin.products.picker-labels') }}"
     data-k-remove="{{ translate('take_it_out') }}" data-k-none="{{ translate('no_product_found') }}">
    <label class="k-field__label" for="bought-together-search">{{ translate('frequently_bought_together') }}</label>
    <input type="hidden" name="bought_together_ids" value="{{ $selectedBoughtTogether }}" data-k-counts>
    <ol class="k-together__chosen" hidden></ol>
    <div class="k-together__ask">
        <input type="search" class="form-control" id="bought-together-search" placeholder="{{ translate('search_to_pick') }}" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="bought-together-found" form="k-of-no-form">
        <div class="k-together__found" id="bought-together-found" role="listbox" hidden></div>
    </div>
    <span class="k-field__hint">{{ translate('these_products_are_suggested_beside_this_one_on_its_page_leave_empty_to_use_what_customers_buy_together') }}</span>
</div>
