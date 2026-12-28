{{-- Deleting a category. A main one asks where its products go; a lower one says where they stay. Pass $height, $action, and for a main one $places: every main category.
     What leaves is written by catalogue.js from the button that opened the window. --}}
<x-k.dialog id="k-leaving" :title="translate('delete_the_category')">
    <form action="{{ $action }}" method="post" class="k-leaving {{ $height === 0 ? 'product-category-update-form-submit' : '' }}" data-k-leaving="{{ $height }}">
        @csrf
        <input type="hidden" name="id" value="">
        <div class="k-leaving__way k-pane k-night">
            <figure class="k-leaving__from"><span class="k-leaving__arch"><img src="" alt="" hidden data-k-leaves="picture"></span><figcaption dir="auto" data-k-leaves="name"></figcaption></figure>
            <p class="k-leaving__moves"><span data-k-leaves="products" class="k-num">0</span><small>{{ translate($height === 0 ? 'products_that_move' : 'products_that_stay') }}</small></p>
            <figure class="k-leaving__to"><span class="k-leaving__arch"><img src="" alt="" hidden data-k-goes="picture"></span><figcaption dir="auto" data-k-goes="name" data-k-nothing="{{ translate('choose_their_new_place') }}">{{ translate('choose_their_new_place') }}</figcaption></figure>
        </div>
        <ul class="k-leaving__says">
            <li data-k-if="products">
                @if ($height === 0)
                    {{ translate('all_its_products_move_to_the_category_you_choose_and_lose_their_sub_category') }}
                @else
                    {{ translate('its_products_stay_in_the_category_above_it_and_are_no_longer_found_under_this_one') }}
                @endif
            </li>
            <li data-k-if="!products">{{ translate('there_are_no_products_in_it_so_nothing_has_to_move') }}</li>
            @if ($height === 0)<li data-k-if="subs">{{ translate('sub_categories_deleted_with_it') }}: <b class="k-num" data-k-leaves="subs"></b></li>@endif
            @if ($height < 2)<li data-k-if="thirds">{{ translate('third_level_categories_deleted_with_it') }}: <b class="k-num" data-k-leaves="thirds"></b></li>@endif
            <li class="is-hard">{{ translate('a_deleted_category_cannot_be_brought_back') }}</li>
        </ul>
        @if ($height === 0)
            <fieldset class="k-leaving__places" data-k-if="products">
                <legend>{{ translate('where_do_the_products_go') }}</legend>
                <div>
                    @foreach ($places as $place)
                        <label class="k-leaving__place" data-k-place="{{ $place['id'] }}">
                            <input type="radio" name="category_id" value="{{ $place['id'] }}" class="visually-hidden">
                            <span class="k-leaving__arch"><img src="{{ getStorageImages(path: $place->icon_full_url, type: 'backend-category') }}" alt="" loading="lazy"></span>
                            <span dir="auto">{{ $place['defaultname'] }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endif
        <footer class="k-leaving__end">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
            <button type="submit" class="btn btn-danger" data-k-ready="{{ translate('move_the_products_and_delete') }}" data-k-plain="{{ translate('delete_the_category') }}">{{ translate('delete_the_category') }}</button>
        </footer>
    </form>
</x-k.dialog>
