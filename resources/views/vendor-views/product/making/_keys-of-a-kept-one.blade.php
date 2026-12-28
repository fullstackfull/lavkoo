<x-k.button variant="primary" class="product-add-requirements-check">
    @if($product->request_status == 2)
        {{ translate('resubmit') }}
    @else
        {{ translate(request('product-gallery') ? 'add_product' : 'save_Changes') }}
    @endif
</x-k.button>
