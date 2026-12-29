{{-- Today's niche of each market: what stands in it, what stood in it before, and the empty one beside it. One market is seen at a time. Pass $niches. --}}
@php
    use App\Services\Storefront\StorefrontChoice;

    $all = $niches->all()->values();
@endphp
<section class="k-stage k-daylight" data-k-posters aria-label="{{ translate('deal_of_the_day') }}: {{ translate('today') }}">
    <time class="k-leaf" datetime="{{ now()->toDateString() }}"><span>{{ dateForItsReaders(now(), 'l') }}</span><b class="k-num">{{ now()->format('j') }}</b><small>{{ dateForItsReaders(now(), 'F Y') }}</small></time>
    <div class="k-daylight__wall">
        @forelse ($all as $niche)
            @php [$deal, $product, $before] = [$niche['deal'], $niche['deal']->product, $niche['before']]; @endphp
            <div class="k-today" data-k-poster="{{ $deal['id'] }}" @if (!$loop->first) hidden @endif>
                <div class="k-altar k-altar--side">
                    @if ($before)
                        <span class="k-altar__arch"><img src="{{ getStorageImages(path: $before->product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy"></span>
                        <span class="k-altar__told">{{ translate('it_stood_here_before') }}</span>
                        <b class="k-altar__name" dir="auto">{{ $before['title'] }}</b>
                    @else
                        <span class="k-altar__arch is-bare"></span>
                        <span class="k-altar__told">{{ translate('nothing_stood_here_before') }}</span>
                    @endif
                </div>
                <article class="k-altar">
                    <span class="k-altar__arch">@if ($product)<img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="">@endif</span>
                    @if ($niche['isSeen'])
                        <span class="k-altar__told">{{ translate('today') }}</span>
                    @else
                        <x-k.badge tone="warning">{{ translate($product ? 'customers_do_not_see_it_the_product_is_not_on_sale' : 'product_not_found') }}</x-k.badge>
                    @endif
                    <h2 class="k-altar__name" dir="auto">{{ $deal['title'] }}</h2>
                    @if ($product)
                        <a href="{{ route('admin.products.view', ['addedBy' => $product['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $product['id']]) }}" dir="auto">{{ $product->nameForItsReader() }}</a>
                        <strong class="k-num">{{ productMoney(product: $product, amount: $product['unit_price']) }}</strong>
                    @endif
                </article>
                <a href="#new" class="k-altar k-altar--side k-altar--next" data-k-make>
                    <span class="k-altar__arch is-bare"><x-k.icon name="plus" :size="26" /></span>
                    <span class="k-altar__told">{{ translate('the_next_one') }}</span>
                    <small>{{ translate('it_takes_this_place_as_soon_as_it_is_added') }}</small>
                </a>
            </div>
        @empty
            <div class="k-today k-today--bare">
                <a href="#new" class="k-altar k-altar--next" data-k-make>
                    <span class="k-altar__arch is-bare"><x-k.icon name="plus" :size="34" /></span>
                    <h2 class="k-altar__name">{{ translate('the_niche_of_the_day_is_empty') }}</h2>
                    <small>{{ translate('choose_one_product_and_customers_see_it_at_once') }}</small>
                </a>
            </div>
        @endforelse
    </div>
    @if ($all->count() > 1)
        <nav class="k-posters__places" aria-label="{{ translate('markets') }}">
            @foreach ($all as $niche)
                <button type="button" data-k-poster-of="{{ $niche['deal']['id'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"><x-k.flag :market="$niche['market']" :size="22" /><span>{{ StorefrontChoice::nameOf($niche['market']) }}</span></button>
            @endforeach
        </nav>
    @endif
</section>
