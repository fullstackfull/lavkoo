{{-- What can be decided about one listing. Expects $listing, $account, $locations, $priceSources, $shareModes, $bag, $errors. Saving settings publishes nothing. --}}
@use('App\Services\Storefront\StorefrontCurrency')
@use('Brick\Math\BigDecimal')
@use('Brick\Math\RoundingMode')
@php
    $manualPrice = $listing->snapshot['manual_price'] ?? null;
    $linkIsWrong = $errors->getBag($bag)->hasAny(['product_id', 'variant_key']);
    $settingsAreWrong = $errors->getBag($bag)->any() && ! $linkIsWrong;
@endphp
@if ($listing->status !== 'ignored')
    <details @if ($linkIsWrong) open @endif>
        <summary>{{ $listing->status === 'mapped' ? translate('change_the_linked_product') : translate('link_to_a_product') }}</summary>
        <form method="POST" action="{{ route('admin.sales-channels.products.link', $listing) }}">@csrf
            <div class="k-askings">
                @include('admin-views.sales-channels.partials._product-picker', ['id' => 'link-product-' . $listing->id, 'name' => 'product_id', 'label' => translate('find_a_product'), 'error' => $errors->getBag($bag)->first('product_id') ?: null])
                <x-k.field :label="translate('variant_key_optional')" for="variant-{{ $listing->id }}">
                    <input class="form-control" id="variant-{{ $listing->id }}" name="variant_key" maxlength="191" value="{{ $listing->variant_key }}">
                </x-k.field>
            </div>
            <x-k.button type="submit" variant="primary" icon="link">{{ translate('link') }}</x-k.button>
        </form>
    </details>

    <details @if ($settingsAreWrong) open @endif>
        <summary>{{ translate('publishing_settings') }}</summary>
        <form method="POST" action="{{ route('admin.sales-channels.products.settings', $listing) }}">@csrf
            <p>{{ translate('saving_settings_publishes_nothing') }}</p>
            <div class="k-couple__two">
                <fieldset>
                    <legend>{{ translate('stock') }}</legend>
                    @include('admin-views.sales-channels.partials._switch', ['name' => 'inventory_publish', 'id' => 'inventory-publish-' . $listing->id, 'label' => translate('publish_confirmed_stock'), 'checked' => (bool) $listing->inventory_publish])
                    <x-k.field :label="translate('stock_location')" for="location-{{ $listing->id }}">
                        <select class="form-select" id="location-{{ $listing->id }}" name="stock_location_id">
                            <option value="">{{ translate('not_set_policy_decides') }}</option>
                            @foreach ($locations as $location)
                                <option value="{{ $location->id }}" @selected((int) $listing->stock_location_id === (int) $location->id)>{{ $location->name }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <div class="k-couple__pair">
                        <x-k.field :label="translate('safety_buffer')" for="buffer-{{ $listing->id }}">
                            <input class="form-control" type="number" min="0" id="buffer-{{ $listing->id }}" name="safety_buffer" value="{{ $listing->safety_buffer }}">
                        </x-k.field>
                        <x-k.field :label="translate('maximum_quantity')" for="cap-{{ $listing->id }}">
                            <input class="form-control" type="number" min="0" id="cap-{{ $listing->id }}" name="max_publish_quantity" value="{{ $listing->max_publish_quantity }}">
                        </x-k.field>
                    </div>
                    <x-k.field :label="translate('stock_share')" for="share-mode-{{ $listing->id }}" :help="translate('stock_share_help')">
                        <select class="form-select" id="share-mode-{{ $listing->id }}" name="stock_share_mode">
                            <option value="">{{ translate('stock_share_equal') }}</option>
                            @foreach ($shareModes as $mode)
                                <option value="{{ $mode }}" @selected($listing->stock_share_mode === $mode)>{{ $labels->stockShareMode($mode) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <div class="k-couple__pair">
                        <x-k.field :label="translate('stock_share_value')" for="share-value-{{ $listing->id }}">
                            <input class="form-control" type="number" min="0" id="share-value-{{ $listing->id }}" name="stock_share_value" value="{{ $listing->stock_share_value }}">
                        </x-k.field>
                        <x-k.field :label="translate('stock_priority')" for="share-priority-{{ $listing->id }}">
                            <input class="form-control" type="number" min="0" id="share-priority-{{ $listing->id }}" name="stock_priority" value="{{ $listing->stock_priority }}">
                        </x-k.field>
                    </div>
                </fieldset>
                <fieldset>
                    <legend>{{ translate('price') }}</legend>
                    @include('admin-views.sales-channels.partials._switch', ['name' => 'price_publish', 'id' => 'price-publish-' . $listing->id, 'label' => translate('publish_manual_prices'), 'checked' => (bool) $listing->price_publish])
                    <x-k.field :label="translate('price_source')" for="price-source-{{ $listing->id }}" :help="$labels->priceSourceHelp($listing->price_source ?: 'internal')">
                        <select class="form-select" id="price-source-{{ $listing->id }}" name="price_source">
                            @foreach ($priceSources as $source)
                                <option value="{{ $source }}" @selected(($listing->price_source ?: 'internal') === $source)>{{ $labels->priceSource($source) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('manual_price') . ($currency ? ' (' . $currency . ')' : '')" for="manual-price-{{ $listing->id }}" :error="$errors->getBag($bag)->first('manual_price') ?: null">
                        <input class="form-control" type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" min="0" id="manual-price-{{ $listing->id }}" name="manual_price" placeholder="{{ translate('not_set') }}"
                               value="{{ $manualPrice === null ? '' : BigDecimal::of((string) $manualPrice)->toScale(app(StorefrontCurrency::class)->decimalsWrittenIn($currency), RoundingMode::HALF_UP) }}">
                    </x-k.field>
                </fieldset>
            </div>
            <x-k.button type="submit" variant="primary">{{ translate('save_settings') }}</x-k.button>
        </form>
    </details>

    <form method="POST" action="{{ route('admin.sales-channels.products.ignore', $listing) }}" onsubmit="return confirm(@js(translate($listing->status === 'mapped' ? 'ignore_linked_listing_confirm' : 'ignore_listing_confirm')))">@csrf
        <button type="submit">{{ translate('ignore_listing') }}</button>
    </form>
@else
    <form method="POST" action="{{ route('admin.sales-channels.products.unignore', $listing) }}">@csrf
        <button type="submit">{{ translate('restore_listing') }}</button>
    </form>
@endif
