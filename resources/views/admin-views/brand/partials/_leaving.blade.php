{{-- Deleting a brand: its products move to another plate first. What leaves is written by catalogue.js from the button that opened the window. --}}
<x-k.dialog id="k-leaving" :title="translate('delete_the_brand')">
    <form action="{{ route('admin.brand.delete') }}" method="post" class="k-leaving k-leaving--plates" data-k-leaving="0">
        @csrf
        <input type="hidden" name="id" value="">
        <div class="k-leaving__way k-pane k-night">
            <figure class="k-leaving__from"><span class="k-leaving__arch"><img src="" alt="" hidden data-k-leaves="picture"></span><figcaption dir="auto" data-k-leaves="name"></figcaption></figure>
            <p class="k-leaving__moves"><span data-k-leaves="products" class="k-num">0</span><small>{{ translate('products_that_move') }}</small></p>
            <figure class="k-leaving__to"><span class="k-leaving__arch"><img src="" alt="" hidden data-k-goes="picture"></span><figcaption dir="auto" data-k-goes="name" data-k-nothing="{{ translate('choose_their_new_brand') }}">{{ translate('choose_their_new_brand') }}</figcaption></figure>
        </div>
        <ul class="k-leaving__says">
            <li data-k-if="products">{{ translate('all_its_products_take_the_brand_you_choose_and_stay_in_their_categories') }}</li>
            <li data-k-if="!products">{{ translate('no_product_wears_it_so_nothing_has_to_move') }}</li>
            <li class="is-hard">{{ translate('a_deleted_brand_cannot_be_brought_back') }}</li>
        </ul>
        <fieldset class="k-leaving__places" data-k-if="products">
            <legend>{{ translate('which_brand_do_they_take') }}</legend>
            <div>
                @foreach ($places as $place)
                    <label class="k-leaving__place" data-k-place="{{ $place['id'] }}">
                        <input type="radio" name="brand_id" value="{{ $place['id'] }}" class="visually-hidden">
                        <span class="k-leaving__arch"><img src="{{ getStorageImages(path: $place->image_full_url, type: 'backend-brand') }}" alt="" loading="lazy"></span>
                        <span dir="auto">{{ $place['defaultname'] }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <footer class="k-leaving__end">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
            <button type="submit" class="btn btn-danger" data-k-ready="{{ translate('move_the_products_and_delete_the_brand') }}" data-k-plain="{{ translate('delete_the_brand') }}">{{ translate('delete_the_brand') }}</button>
        </footer>
    </form>
</x-k.dialog>
