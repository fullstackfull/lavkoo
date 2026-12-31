{{-- One product of a list. Pass $at (its place), $product, null for the pattern the script copies, $of (the form), $shown (what stands beside it) and $mayBe (what may). --}}
<li data-k-goods-one draggable="true">
    <input type="hidden" name="products[{{ $at }}][id]" value="{{ $product?->id }}" data-k-goods-id>
    <img src="{{ $product ? getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') : '' }}" alt="" width="52" height="52">
    <b dir="auto">{{ $product?->nameForItsReader() }}</b>
    <input class="form-control" type="text" name="products[{{ $at }}][step]" maxlength="60" dir="auto" value="{{ $product?->pivot->step }}" placeholder="{{ translate('step_or_use') }}" aria-label="{{ translate('step_or_use') }}">
    <input class="form-control" type="text" name="products[{{ $at }}][says]" maxlength="300" dir="auto" value="{{ $product?->pivot->says }}" placeholder="{{ translate('what_they_say_about_it') }}" aria-label="{{ translate('what_they_say_about_it') }}">
    <span class="k-people__move">
        @if ($product && isset($shared["product-$product->id"]))@include('web-views.member._share', ['choice' => "product-$product->id", 'named' => $product->nameForItsReader(), 'looks' => 'k-round k-round--small'])@endif
        <button type="button" class="k-round k-round--small" data-k-goods-move="-1" aria-label="{{ translate('move_it_up') }}"><x-k.icon name="chevron-up" :size="16" /></button>
        <button type="button" class="k-round k-round--small" data-k-goods-move="1" aria-label="{{ translate('move_it_down') }}"><x-k.icon name="chevron-down" :size="16" /></button>
        <button type="button" class="k-round k-round--small" data-k-goods-out aria-label="{{ translate('take_this_product_out') }}"><x-k.icon name="close" :size="16" /></button>
    </span>
    @if ($mayBe)@include('admin-views.profiles._beside')@endif
</li>
