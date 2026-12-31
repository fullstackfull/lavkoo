{{-- What a search in the small shop found, or all the goods of the shop behind it. Expects $goods and $smallShop. --}}
<section class="lk-person__list" aria-labelledby="lk-own-goods" id="goods">
    @if ($smallShop['search'] !== '')
        <h1 class="lk-own-found" id="lk-own-goods">{{ translate('results_for') }} <bdi>{{ $smallShop['search'] }}</bdi></h1>
        <p class="lk-person__intro">{{ translate('products') }}: {{ $goods->total() }}</p>
    @else
        <h2 id="lk-own-goods">{{ translate('all_products') }}</h2>
    @endif
    @if ($goods->isEmpty())
        <x-lk.empty :title="translate('nothing_of_this_name_is_in_this_small_shop')">
            <a class="lk-btn is-main" href="{{ $smallShop['home'] }}">{{ translate('see_all') }}</a>
        </x-lk.empty>
    @else
        <div class="lk-person__goods">
            @foreach ($goods as $product)
                <div>@include('web-views.partials._inline-single-product-without-eye', ['product' => $product])</div>
            @endforeach
        </div>
        <x-lk.pager :pages="$goods" />
    @endif
</section>
