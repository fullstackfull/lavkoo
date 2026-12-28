@extends('layouts.seller.app')

@section('title', translate('nav_products'))

@php
    use App\Services\SellerCenter\IssueAction;
    use App\Services\SellerCenter\Lists\ProductList;

    $sorts = ['product' => translate('product'), 'price' => translate('price'), 'stock' => translate('stock')];
    $isNarrowed = $filters->isFiltered();
    $words = ['active' => 'is_offered', 'draft' => 'is_hidden', 'under_review' => 'waits_for_the_platform', 'rejected' => 'was_turned_down', 'out_of_stock' => 'is_sold_out'];
    $mayChange = app(\App\Services\Marketplace\OpenDoors::class)->may('products.manage');
@endphp

@section('content')
    <div class="k-offers">
        <x-k.page-header :title="translate('nav_products')">
            <x-slot:actions>
                @if ($mayChange)<a class="k-btn k-btn--secondary" href="{{ url('vendor/products/bulk-import') }}"><x-k.icon name="upload" :size="16" /> {{ translate('bulk_import') }}</a>@endif
                @if ($mayChange)<a class="k-btn k-btn--primary" href="{{ url('vendor/products/add') }}"><x-k.icon name="plus" :size="16" /> {{ translate('nav_add_product') }}</a>@endif
            </x-slot:actions>
        </x-k.page-header>

        <x-k.data-view searchName="q" :searchValue="request('q', '')" :searchPlaceholder="translate('name_sku_barcode')">
            <x-slot:quick>
                @foreach (ProductList::VIEWS as $key => $view)
                    <a class="k-quick" href="{{ $key === 'all' ? route('seller.products.index') : route('seller.products.index', ['view' => $key]) }}" @if ($currentView === $key) aria-current="true" @endif>{{ translate($view['label']) }}@if ($currentView === $key) <span class="k-num">{{ number_format($products->total()) }}</span>@endif</a>
                @endforeach
            </x-slot:quick>
            <x-slot:actions>@include('seller-views.partials._asks-open')</x-slot:actions>
            @if ($isNarrowed && $filters->chips())
                <x-slot:filters>@include('seller-views.partials._narrowed')</x-slot:filters>
            @endif

            @if ($state === 'normal')
                <ul class="k-offers__list">
                    @foreach ($products as $product)
                        @php
                            $status = $list->statusOf($product);
                            [$quality, $missing] = $list->listingQuality($product);
                            $issue = $issues[$product->id] ?? null;
                            $action = $issue ? IssueAction::resolve($issue->action_key, $issue->action_params) : null;
                            $stock = (int) $product->current_stock;
                            /* What is missing stands in the row already: such a warning is not told a second time. */
                            $isOnlyUntold = $issue?->title === 'insight_listing_incomplete' && $missing !== [];
                            $editUrl = $mayChange ? url('vendor/products/update/' . $product->id) : url('vendor/products/view/' . $product->id);
                        @endphp
                        <li class="k-offer" data-k-goes="{{ $editUrl }}">
                            <img class="k-offer__face" src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="76" height="92" loading="lazy">
                            <div class="k-offer__said">
                                <a href="{{ $editUrl }}" dir="auto">{{ $product->getRawOriginal('name') }}</a>
                                @if ($product->brand?->default_name || $product->category?->default_name)<small dir="auto">{{ implode(translate('list_comma'), array_filter([$product->brand?->default_name, $product->category?->default_name])) }}</small>@endif
                                @if ($product->code)<small><bdi class="k-num" dir="ltr">{{ $product->code }}</bdi></small>@endif
                            </div>
                            <div class="k-offer__told">
                                <i @class(['k-offer__line', 'is-whole' => $quality >= 80]) style="--k-part:{{ $quality }}" aria-hidden="true"></i>
                                <p dir="auto">@if ($missing === []){{ translate('everything_is_told') }}@else{{ translate('still_missing') }}: {{ implode(translate('list_comma'), array_map(static fn (string $one): string => translate('listing_needs_' . $one), $missing)) }}@endif</p>
                                @if ($isOnlyUntold && $mayChange)<a class="k-offer__tell" href="{{ $editUrl }}">{{ translate('fix_product') }}</a>@endif
                            </div>
                            <span class="k-offer__price k-num">{{ productMoney(product: $product, amount: $product->unit_price) }}</span>
                            <span @class(['k-offer__stock', 'is-out' => $stock <= 0])>{{ translate('stock') }}: <b class="k-num">{{ number_format($stock) }}</b></span>
                            <span class="k-offer__state is-{{ $status }}"><i aria-hidden="true"></i>{{ translate($words[$status]) }}</span>
                            @if ($issue && !$isOnlyUntold)
                                <div class="k-offer__wrong">
                                    <x-k.icon name="alert" :size="18" />
                                    <p dir="auto">{{ $issue->body ?: translate($issue->title) }}</p>
                                    @if ($action['href'] && $issue->action_key !== 'open_product')<a class="k-btn k-btn--secondary k-btn--sm" href="{{ $action['href'] }}">{{ $action['label'] }}</a>@elseif ($mayChange)<a class="k-btn k-btn--secondary k-btn--sm" href="{{ $editUrl }}">{{ translate('fix_product') }}</a>@endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <x-slot:pager><x-sc.pager :paginator="$products" /></x-slot:pager>
            @elseif ($isNarrowed)
                <x-k.empty scene="search_none" :title="translate('no_products_match_these_filters')" :text="translate('adjust_or_clear_the_filters_to_see_more')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ $filters->urlClearAll() }}">{{ translate('clear_all_filters') }}</a></x-slot:action>
                </x-k.empty>
            @elseif ($state === 'no_results')
                <x-k.empty scene="shelf" :title="translate('nothing_stands_here_now')" :text="translate('no_product_of_yours_is_in_this_state')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.products.index') }}">{{ translate('all_products') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="shelf" :title="translate('no_products_yet')" :text="translate('add_your_first_product_to_start_selling')">
                    <x-slot:action>@if ($mayChange)<a class="k-btn k-btn--primary" href="{{ url('vendor/products/add') }}">{{ translate('nav_add_product') }}</a>@endif</x-slot:action>
                </x-k.empty>
            @endif
        </x-k.data-view>
    </div>
    @include('seller-views.partials._asks', ['title' => translate('which_products_do_you_want'), 'action' => route('seller.products.index')])
@endsection
