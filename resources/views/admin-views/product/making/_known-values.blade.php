{{-- The values the shop has recorded for an attribute in the market of the product. They are offered, and anything else can still be written (B-18). --}}
@php
    use App\Services\Catalogue\AttributeOptionValues;
    use App\Services\Storefront\StorefrontCatalog;
    use App\Services\Storefront\StorefrontContext;

    $market ??= data_get($product ?? null, StorefrontCatalog::COLUMN)
        ?? (app()->bound(StorefrontContext::class) ? app(StorefrontContext::class)->storefront : null);
    $recordedValues = app(AttributeOptionValues::class)->valuesFor($attributeId, $market);
@endphp
@if (count($recordedValues) > 0)
    <div class="k-kinds__known recorded-option-values" data-target-input="choice-options-{{ $attributeId }}">
        @foreach ($recordedValues as $value => $label)
            <button type="button" class="k-kinds__one recorded-option-value" data-value="{{ $value }}"><x-k.icon name="plus" :size="13" /><bdi>{{ $label }}</bdi></button>
        @endforeach
    </div>
@endif
