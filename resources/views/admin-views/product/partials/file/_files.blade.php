{{-- The files of a digital product: what each is called, what it costs, and the file itself to look into. --}}
<section class="k-kinds k-kinds--files" aria-label="{{ translate('variations') }}">
    <h2 class="k-title">{{ translate('variations') }} <span class="k-num">{{ count($product->digitalVariation) }}</span></h2>
    <ul>
        @foreach ($product->digitalVariation as $variation)
            <li>
                <x-k.icon name="file" :size="26" />
                <span class="k-kinds__said"><strong dir="auto">{{ $variation->variant_key ?? '-' }}</strong><small class="k-num" title="{{ translate('SKU') }}">{{ $variation->sku }}</small></span>
                <span class="k-num">{{ productMoney(product: $product, amount: $variation->price) }}</span>
                @if ($product->digital_product_type == 'ready_product')
                    <button type="button" class="k-round getDownloadFileUsingFileUrl" title="{{ !is_null($variation->file_full_url['path']) ? translate('download') : translate('File_not_found') }}" aria-label="{{ !is_null($variation->file_full_url['path']) ? translate('download') : translate('File_not_found') }}"
                            data-file-path="{{ $variation->file_full_url['path'] }}"><x-k.icon name="download" :size="17" /></button>
                @endif
            </li>
        @endforeach
    </ul>
</section>
