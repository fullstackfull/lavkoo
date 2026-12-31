{{-- The making of a product of this shop, the same for a new one and for one that is changed: its own card, written on directly, and beside it a sheet with the rest. --}}
@php
    use App\Services\Catalog\WhatSavingDoes;

    $product ??= null;
    $isCopied = (bool) request('product-gallery');
    $saving = app(WhatSavingDoes::class)->of(product: $isCopied ? null : $product);
@endphp
<div class="k-own k-bench" data-k-bench>
    @if (count($languages) > 1)
        <div class="k-own__language">
            <span>{{ translate('you_write_in') }}</span>
            <x-k.languages>
                @foreach ($languages as $lang)
                    <span class="nav-link form-system-language-tab {{ $lang == $defaultLanguage ? 'active' : '' }}" id="{{ getLanguageCode($lang) }}-link">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</span>
                @endforeach
            </x-k.languages>
        </div>
    @endif
    <div class="k-own__parts">
        @include('vendor-views.product.making._card')
        <div class="k-pane k-sheet k-own__sheet">
            @include('vendor-views.product.making._about')
            @include('vendor-views.product.making._pictures')
            @include('vendor-views.product.making._sizes-and-colours')
            @include('vendor-views.product.making._the-file')
            @include('partials._facts-of-a-product')
            @include('vendor-views.product.making._details')
            @include('vendor-views.product.making._search-engines')
            @include('vendor-views.product.making._after-saving')
            <x-k.save :making="!$product || $isCopied">@includeWhen(!$product, 'vendor-views.product.making._keys-of-a-new-one')@includeWhen((bool) $product, 'vendor-views.product.making._keys-of-a-kept-one')</x-k.save>
        </div>
    </div>
</div>
