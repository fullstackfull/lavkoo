{{-- What a customer keeps, on a shelf; also what the answer to a taken-away product carries. --}}
@if ($wishlists->count() > 0)
    <div class="lk-keepsakes">
        @foreach ($wishlists as $wishlist)
            @if ($wishlist->productFullInfo)
                <div id="row_id{{ $wishlist['product_id'] }}" data-product="{{ $wishlist['product_id'] }}"><x-k.product-card :product="$wishlist->productFullInfo" :aboveTheFold="false" /></div>
            @else
                <div id="row_id{{ $wishlist['product_id'] }}" class="lk-keepsakes__gone">
                    <x-lk.scene name="shelf" :height="90" />
                    <p>{{ translate('the_shop_does_not_have_this_product_any_more') }}</p>
                    <x-lk.button kind="line" small class="function-remove-wishList" :data-id="$wishlist['product_id']">{{ translate('remove') }}</x-lk.button>
                </div>
            @endif
        @endforeach
    </div>
@endif
<x-lk.empty scene="heart" :title="translate('what_you_love_stands_here')" :text="translate('press_the_heart_on_a_product_and_it_waits_for_you_here')" class="{{ $wishlists->count() > 0 ? 'd-none' : '' }}" data-lk-shelf-empty>
    <x-lk.button kind="main" :href="route('products')">{{ translate('explore_more') }}</x-lk.button>
</x-lk.empty>
<x-lk.pager :pages="$wishlists" class="mt-4" />
