{{--
    The product on the counter of the shop: its photograph stands at one end, and beside it a bottle for each of its kinds, filled as high as what is left of it.
    The number of each is set where it stands, and kept with one press. What is sent as a file stands there as a paper to be opened.
--}}
@php
    use App\Services\Catalog\ProductShelf;
    use App\Services\Catalog\ShopWindow;

    $before = productMoney(product: $product, amount: $product->unit_price);
    $reduced = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $product->unit_price, from: 'panel');
    $isPhysical = $product->product_type === 'physical';
    $kinds = $isPhysical ? (json_decode($product['variation'] ?? '[]', true) ?: []) : [];
    $left = (int) $product->current_stock;
    [$tone, $word] = match ($state) {
        ShopWindow::WAITING => ['info', translate('waits_for_the_platform')],
        ShopWindow::SENT_BACK => ['danger', translate('sent_back_to_you')],
        ShopWindow::HIDDEN => ['neutral', translate('taken_out_by_you')],
        ShopWindow::SOLD_OUT => ['danger', translate('Out_of_Stock')],
        ShopWindow::LOW => ['warning', translate('running_low')],
        default => ['success', translate('offered_for_sale')],
    };
    $standing = $kinds === []
        ? [['field' => 'current_stock', 'name' => translate('current_Stock'), 'left' => $left]]
        : array_map(static fn (array $kind): array => ['field' => 'qty_' . $kind['type'], 'name' => $kind['type'], 'left' => (int) $kind['qty'], 'kind' => $kind], array_values($kinds));
    $shapes = ['drop', 'square', 'round', 'pump'];
@endphp
<section class="k-counter" data-k-niche>
    <div class="k-counter__still">
        <div class="k-counter__photo">
            @foreach ($photographs as $place => $photograph)
                <a href="{{ $photograph }}" data-lightbox="products-details-image" data-k-photograph="{{ $place }}" @if ($place > 0) hidden @endif title="{{ translate('view') }}"><img src="{{ $photograph }}" alt="{{ $place === 0 ? $product['name'] : '' }}" width="600" height="700" @if ($place > 0) loading="lazy" @endif></a>
            @endforeach
        </div>
        <div class="k-counter__front k-counter__small">
            @if (count($photographs) > 1)
                <div class="k-file__small">
                    @foreach ($photographs as $place => $photograph)
                        <button type="button" data-k-show="{{ $place }}" aria-pressed="{{ $place === 0 ? 'true' : 'false' }}" aria-label="{{ translate('image') }} {{ $place + 1 }}"><img src="{{ $photograph }}" alt="" width="50" height="60" loading="lazy"></button>
                    @endforeach
                </div>
            @endif
            <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-toggle="offcanvas" data-target="#offcanvasEditImages"><x-k.icon name="camera" :size="16" /> {{ translate('Edit_Images') }}</button>
        </div>
    </div>

    <div class="k-counter__side">
        <div class="k-counter__told">
            <p class="k-file__from">
                <x-k.badge :tone="$tone">{{ $word }}</x-k.badge>
                @if ($productActive && $isActive)
                    <a href="{{ route('product', $product['slug']) }}" target="_blank">{{ translate('View in Website') }}</a>
                @endif
                @if ($product->added_by == 'seller' && isset($product->seller->shop))
                    <a href="{{ route('vendor-shop', ['slug' => $product->seller->shop->slug]) }}" target="_blank">{{ translate('Visit_Shop') }}</a>
                @endif
                <span>{{ translate('products_of_your_shop') }}: <span class="k-num">{{ number_format($shopHas) }}</span></span>
            </p>
            @foreach ($languages as $language)
                <div class="lang-form" id="{{ $language }}-form" data-k-told="{{ $language }}" @if ($language !== $defaultLanguage) hidden @endif>
                    <h2 class="k-file__name" dir="auto">{{ $nameIn($language) }}</h2>
                    @if (trim(strip_tags($toldIn($language))) !== '')
                        <p class="k-file__words" dir="auto">{{ Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $toldIn($language)))))), 220) }}</p>
                    @else
                        <p class="k-file__words is-none">{{ translate('nothing_is_told_of_it_yet') }}</p>
                    @endif
                </div>
            @endforeach
            <div class="k-file__tongues">
                <x-k.languages>
                    @foreach ($languages as $language)
                        <a class="nav-link action-for-lang-tab lang-link {{ $language === $defaultLanguage ? 'active' : '' }}" href="javascript:" role="tab" id="{{ $language }}-link" data-k-tongue="{{ $language }}">{{ languageNameForItsReaders(code: $language, name: ucfirst(getLanguageName($language))) }}</a>
                    @endforeach
                </x-k.languages>
                <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-toggle="offcanvas" data-target="#offcanvasProductDetails">{{ translate('See_More') }}</button>
            </div>
            <div class="k-file__price">
                <strong class="k-num">{{ $reduced }}</strong>
                @if ($reduced !== $before)<del class="k-num">{{ $before }}</del>@endif
                @if (getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0)
                    <x-k.badge tone="accent" :dot="false">{{ translate($product->clearanceSale ? 'Clearance_Sale' : 'discount') }} <span class="k-num">{{ getProductPriceByType(product: $product, type: 'discount', result: 'string') }}</span></x-k.badge>
                @endif
            </div>
        </div>

        @if ($isPhysical)
            <form class="k-counter__stock" action="{{ route('vendor.products.update-quantity') }}" method="post" data-k-counts data-limit="{{ $limit }}">
                @csrf
                <input type="hidden" name="product_id" value="{{ $product['id'] }}">
                <input type="hidden" name="opened_shelf" value="{{ \App\Services\Marketplace\ShelfAsTheFormOpened::of(product: $product) }}">
                @if ($kinds !== [])<input type="hidden" name="current_stock" value="{{ $left }}" data-k-sum>@endif
                <ul class="k-counter__bottles" aria-label="{{ translate('current_Stock') }}">
                    @foreach ($standing as $place => $one)
                        @php([$stands, $level] = ProductShelf::bottleOf(left: $one['left'], limit: $limit))
                        <li data-k-count-of="{{ $one['left'] }}" data-state="{{ $stands }}">
                            <i data-k-bottle="{{ $shapes[($product['id'] + $place) % 4] }}" data-k-level="{{ $level }}" data-k-state="{{ $stands }}" aria-hidden="true"></i>
                            <div class="k-counter__front">
                                <label for="counted-{{ $place }}" dir="auto" title="{{ $one['name'] }}">{{ $one['name'] }}</label>
                                @isset($one['kind'])
                                    @include('vendor-views.product.partials.file._kind-as-posted', ['kind' => $one['kind']])
                                @endisset
                                @if ($isCountedByAWarehouse)
                                    <b class="k-num">{{ number_format($one['left']) }}</b>
                                @else
                                    <span class="k-tally__box">
                                        <button type="button" data-k-by="-1" aria-label="{{ translate('decrease') }}">−</button>
                                        <input class="k-num" type="number" id="counted-{{ $place }}" name="{{ $one['field'] }}" value="{{ $one['left'] }}" min="0" @isset($one['kind']) max="100000" @endisset step="1" required inputmode="numeric">
                                        <button type="button" data-k-by="1" aria-label="{{ translate('increase') }}">+</button>
                                    </span>
                                @endif
                                @isset($one['kind'])
                                    <small><span class="k-num">{{ productMoney(product: $product, amount: $one['kind']['price']) }}</span> <span class="k-num" title="{{ translate('SKU') }}">{{ $one['kind']['sku'] }}</span></small>
                                @endisset
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="k-counter__keep">
                    @if ($isCountedByAWarehouse)
                        <p>{{ translate('stock_is_set_by_the_warehouse_sync') }}</p>
                    @else
                        <p class="k-counter__lasts">
                            @if ($kinds !== [])<span>{{ translate('altogether') }}: <b class="k-num" data-k-altogether>{{ number_format($left) }}</b></span>@endif
                            @if ($left <= 0)
                                <span>{{ translate('nobody_can_buy_it_until_you_fill_it') }}</span>
                            @elseif ($recently > 0)
                                <span>{{ translate('days_it_lasts_at_this_pace') }}: <b class="k-num">{{ number_format((int) floor($left / ($recently / 30))) }}</b></span>
                            @endif
                        </p>
                        <div class="k-counter__do" hidden data-k-changed>
                            <button type="submit" class="k-btn k-btn--primary">{{ translate('keep_this_count') }}</button>
                            <button type="reset" class="k-btn k-btn--ghost">{{ translate('undo') }}</button>
                        </div>
                    @endif
                </div>
            </form>
        @elseif (count($product->digitalVariation) > 0)
            <div class="k-counter__stock">
                <ul class="k-counter__bottles k-counter__bottles--files" aria-label="{{ translate('variations') }}">
                    @foreach ($product->digitalVariation as $variation)
                        <li>
                            <i class="k-counter__paper" aria-hidden="true"><x-k.icon name="file" :size="26" /></i>
                            <div class="k-counter__front">
                                <label dir="auto">{{ $variation->variant_key ?? '-' }}</label>
                                <b class="k-num">{{ productMoney(product: $product, amount: $variation->price) }}</b>
                                <small class="k-num" title="{{ translate('SKU') }}">{{ $variation->sku }}</small>
                                @if ($product->digital_product_type == 'ready_product')
                                    <button type="button" class="k-btn k-btn--secondary k-btn--sm getDownloadFileUsingFileUrl" data-file-path="{{ $variation->file_full_url['path'] }}">{{ !is_null($variation->file_full_url['path']) ? translate('download') : translate('File_not_found') }}</button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @else
            <p class="k-counter__stock k-counter__plain"><span class="k-counter__front">{{ translate('sent_as_a_file') }}</span></p>
        @endif
    </div>
</section>
