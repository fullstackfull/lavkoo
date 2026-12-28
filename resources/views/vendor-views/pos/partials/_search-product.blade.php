{{-- What the search of the shop's till answers. --}}
@forelse ($products as $product)
    @include('partials.till._found', ['soldIn' => null])
@empty
    <p class="k-found__none">{{ translate('No_Product_Found') }}</p>
@endforelse
