@php
    use App\Services\Storefront\LegalEntityRegistry;
    use App\Services\Storefront\ProductCountry;
    use App\Services\Storefront\StorefrontChoice;

    $isExistingProduct = isset($product) && !request('product-gallery');
@endphp
@if (ProductCountry::isTracked())
    @php
        $chosenCountry = (string) old('storefront_country', isset($product) ? $product->storefront_country : ProductCountry::defaultCountry());
        // The company that sells the product: the one an existing product names, and the one registered for the chosen country for a product that
        // does not exist yet. Nothing is read or drawn while legal entities are off, before the migration has run, or while that country has no
        // registered company, so a page of the default storefront with an empty registry is the page it is today.
        $sellingCompany = $isExistingProduct
            ? app(LegalEntityRegistry::class)->forProduct(product: $product, country: $chosenCountry)
            : app(LegalEntityRegistry::class)->forCountry(country: $chosenCountry);
    @endphp
    <x-k.field :label="translate('product_country')" for="storefront-country" :hint="$isExistingProduct ? translate('it_stays_in_the_market_it_was_made_for') : translate('it_cannot_be_moved_to_another_market_later')">
        @if ($isExistingProduct)
            <div class="k-land-of-it">
                <x-k.flag :market="$chosenCountry" :size="34" />
                <input type="text" id="storefront-country" class="form-control" value="{{ ProductCountry::label(country: (string) $product->storefront_country) }}" disabled>
            </div>
        @else
            <x-k.choose for="storefront-country" class="k-lands" :label="translate('product_country')">
                @foreach (ProductCountry::options() as $country)
                    <x-k.choice :value="$country"><x-k.flag :market="$country" :size="24" />{{ StorefrontChoice::nameOf(country: $country) }}</x-k.choice>
                @endforeach
            </x-k.choose>
            <div class="select-wrapper">
                <select class="form-select" name="storefront_country" id="storefront-country">
                    @foreach (ProductCountry::options() as $country)
                        <option value="{{ $country }}"
                            {{ old('storefront_country', isset($product) ? $product->storefront_country : ProductCountry::defaultCountry()) === $country ? 'selected' : '' }}>
                            {{ ProductCountry::label(country: $country) }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endif
    </x-k.field>
    @if ($sellingCompany)
        <x-k.field :label="translate('selling_company')" for="selling-company" :hint="translate('it_follows_from_the_market')">
            <input type="text" id="selling-company" class="form-control" value="{{ $sellingCompany->legal_name }}" disabled>
        </x-k.field>
    @endif
@endif
