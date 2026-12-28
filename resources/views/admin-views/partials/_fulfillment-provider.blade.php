{{-- Who packs and sends a product of the platform. Expects $product on edit; omit it on create. --}}
@php
    use App\Services\Fulfillment\FulfillmentSchema;
    use App\Services\Fulfillment\ProductFormProviderSelection;
    use App\Services\Fulfillment\ProductFulfillmentPanel;
@endphp
@if (FulfillmentSchema::productColumnReady() && !request('product-gallery') && ($product->added_by ?? 'admin') === 'admin')
    @php
        $fulfillmentPanel = app(ProductFulfillmentPanel::class)->for(isset($product) ? (int) $product->id : null);
        $canChooseProvider = app(ProductFormProviderSelection::class)->mayChoose($product->storefront_country ?? null);
        $nameOfProvider = static fn (?string $provider): string => config("fulfillment.providers.{$provider}.label", translate('fulfillment_provider_default'));
    @endphp
    <div class="k-field k-packs">
        <span class="k-field__label">{{ translate('fulfillment_provider') }}</span>
        <p class="k-field__hint">{{ translate('fulfillment_provider_help') }}</p>
        <div class="k-choices" role="radiogroup" aria-label="{{ translate('fulfillment_provider') }}">
            @foreach ($fulfillmentPanel['choices'] as $choice)
                <div class="k-choice">
                    <input class="form-check-input" type="radio" name="{{ \App\Services\Fulfillment\ProductFormProviderSelection::FIELD }}" id="fulfillment_provider_{{ $choice['value'] }}" value="{{ $choice['value'] }}"
                           @checked($choice['value'] === $fulfillmentPanel['current']) @disabled(!$canChooseProvider || !$choice['selectable'])>
                    <label for="fulfillment_provider_{{ $choice['value'] }}">{{ $choice['provider'] ? $choice['provider']->label() : translate('fulfillment_provider_default') }}</label>
                    <div class="k-choice__more">
                        {{ translate($choice['provider'] ? 'fulfillment_provider_hint_' . $choice['provider']->value : 'fulfillment_provider_hint_default') }}
                        @if ($choice['reason'])
                            <b class="is-bad">{{ translate($choice['reason']) }}</b>
                        @elseif ($choice['warning'] ?? null)
                            <b class="is-warned">{{ translate($choice['warning']) }} ({{ $choice['kept_with_the_old_provider'] }})</b>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @unless ($canChooseProvider)
            <x-k.word>{{ translate('fulfillment_provider_permission_required') }}</x-k.word>
        @endunless
        @if ($fulfillmentPanel['stockControlledBy'])
            <x-k.word>{{ translate('stock_controlled_by_warehouse_notice') }}</x-k.word>
        @endif
        @if ($fulfillmentPanel['mappings']->isNotEmpty())
            <h3 class="k-packs__title">{{ translate('provider_product_links') }}</h3>
            <ul class="k-packs__links">
                @foreach ($fulfillmentPanel['mappings'] as $mapping)
                    <li>
                        <strong>{{ $nameOfProvider($mapping->provider) }}</strong>
                        <span class="k-packs__state">{{ translate('mapping_status_' . $mapping->status->value) }}</span>
                        <dl>
                            <div><dt>{{ translate('provider_product_id') }}</dt><dd><bdi>{{ $mapping->external_id }}</bdi></dd></div>
                            @if ($mapping->external_sku)<div><dt>{{ translate('SKU') }}</dt><dd><bdi>{{ $mapping->external_sku }}</bdi></dd></div>@endif
                            <div><dt>{{ translate('provider_stock') }}</dt><dd>@if ($mapping->provider_stock !== null)<bdi class="k-num">{{ $mapping->provider_stock }}</bdi>@endif {{ translate('stock_source_' . $mapping->stock_source->value) }}</dd></div>
                        </dl>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($fulfillmentPanel['history']->isNotEmpty())
            <h3 class="k-packs__title">{{ translate('fulfillment_provider_history') }}</h3>
            <ol class="k-packs__history">
                @foreach ($fulfillmentPanel['history'] as $change)
                    <li>
                        <span>{{ translate('from') }} <b>{{ $nameOfProvider($change->from_provider) }}</b> {{ translate('to') }} <b>{{ $nameOfProvider($change->to_provider) }}</b></span>
                        <time datetime="{{ $change->created_at?->toIso8601String() }}">{{ dateForItsReaders($change->created_at, 'j F Y, g:i A') }}</time>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
@endif
