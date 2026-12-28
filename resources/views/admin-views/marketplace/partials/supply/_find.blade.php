{{-- The number of a product, asked for by its name. $id names the field, $value is what stands in it, $known the product it belongs to, $goes sends the form as soon as one is chosen. --}}
<div class="k-find" data-k-find="{{ route('admin.marketplace.goods.find') }}" data-k-find-says="{{ translate('write_its_name_or_its_number') }}" data-k-find-none="{{ translate('no_product_has_this_name') }}"
     @if ($known ?? null) data-k-find-known="{{ json_encode($known) }}" @endif @if ($goes ?? false) data-k-find-goes @endif>
    <input type="number" name="product_id" id="{{ $id }}" value="{{ $value ?? '' }}" class="form-control" min="1" placeholder="{{ translate('product_id') }}" @required($required ?? false)>
</div>
