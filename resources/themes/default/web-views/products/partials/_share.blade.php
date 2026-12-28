<x-lk.window :id="$at . 'lk-share'" kind="near" :title="translate('share')">
    @include('layouts.front-end.partials.modal._share-ways', ['link' => route('product', $product->slug)])
</x-lk.window>
