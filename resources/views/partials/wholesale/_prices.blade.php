{{-- The prices of one group, written by the administration or by a seller. $sellerId is whose goods they are, $to makes the address of a door, $findsAt finds a product by its name. --}}
@php $done = session('wholesale_sheet'); @endphp
@if ($done)
    <div @class(['k-word', 'k-word--good' => $done['refused'] === [], 'k-word--warning' => $done['refused'] !== []]) role="status">
        <x-k.icon :name="$done['refused'] === [] ? 'check' : 'alert'" :size="17" />
        <div>
            <p>{{ translate('prices_written') }}: <b class="k-num">{{ $done['written'] }}</b> · {{ translate('prices_taken_away') }}: <b class="k-num">{{ $done['taken'] }}</b> · {{ translate('lines_that_were_not_taken') }}: <b class="k-num">{{ count($done['refused']) }}</b></p>
            @if ($done['refused'] !== [])<ul>@foreach (array_slice($done['refused'], 0, 20) as $line)<li>{{ translate('line') }} {{ $line['line'] }}@if ($line['code'] !== '') <bdi>{{ $line['code'] }}</bdi>@endif: {{ $line['why'] }}</li>@endforeach</ul>@endif
        </div>
    </div>
@endif

<x-k.pane class="k-trade__prices" :title="translate('prices_of_its_own')" :note="translate('the_lowest_price_that_holds_counts_and_never_two_on_top_of_each_other')">
    <form method="post" action="{{ $to('store') }}" class="k-trade__add">
        @csrf
        <div class="k-field k-trade__what"><label for="product_id">{{ translate('product') }}</label><x-k.pick :url="$findsAt" :says="translate('write_its_name_or_its_number')" only><input type="number" class="form-control" id="product_id" name="product_id" required></x-k.pick></div>
        <div class="k-field"><label for="variant">{{ translate('kind_if_only_one') }}</label><select class="form-select" id="variant" name="variant" data-k-kinds="{{ translate('every_kind') }}"><option value="">{{ translate('every_kind') }}</option></select></div>
        <div class="k-field"><label for="from_quantity">{{ translate('from_how_many_pieces') }}</label><input class="form-control" type="number" min="1" id="from_quantity" name="from_quantity" value="{{ old('from_quantity', 1) }}" required></div>
        <div class="k-field"><label for="price">{{ translate('price_of_one') }} (<bdi>{{ withinTheMarketOf(market: $group->storefront_country, callback: static fn (): string => getCurrencyCode()) }}</bdi>)</label><input class="form-control" type="number" step="any" min="0" id="price" name="price" value="{{ old('price') }}" required></div>
        <button class="k-btn k-btn--primary">{{ translate('write_the_price') }}</button>
    </form>

    @if ($products->isEmpty() && requestString('search') === '')
        <x-k.empty icon="tag" :title="translate('no_price_of_its_own_yet')" :text="translate('write_one_above_or_bring_many_in_a_sheet')" />
    @else
        <form method="get" class="k-search k-trade__search" role="search"><x-k.icon name="search" :size="15" /><input type="search" class="k-input" name="search" value="{{ requestString('search') }}" placeholder="{{ translate('write_its_name_or_its_number') }}" aria-label="{{ translate('search') }}"></form>
        <ul class="k-trade__goods">
            @forelse ($products as $product)
                <li>
                    <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy" width="56" height="66">
                    <span class="k-trade__called"><b dir="auto">{{ $product->nameForItsReader() }}</b><small><bdi>{{ $product->code }}</bdi><span>{{ translate('everybody_pays') }} <bdi class="k-num">{{ productMoney(product: $product, amount: $list->publicPriceOf(product: $product)) }}</bdi></span></small></span>
                    <ol class="k-stairs">
                        @foreach ($list->stairs(product: $product, sellerId: $sellerId) as $step)
                            <li @class(['is-below' => $step['is_below_cost'], 'is-idle' => $step['is_no_lower']]) style="--k-part: {{ $step['part'] }}%">
                                <span class="k-stairs__price k-num">{{ productMoney(product: $product, amount: $step['price']) }}</span>
                                <i aria-hidden="true"></i>
                                <span class="k-stairs__from">@if ($step['variant'] !== '')<bdi>{{ $step['variant'] }}</bdi> @endif{{ translate('from') }} <b class="k-num">{{ $step['from'] }}</b></span>
                                @if ($step['is_below_cost'])<em>{{ translate('below_what_it_costs') }}</em>@elseif ($step['is_no_lower'])<em>{{ translate('everybody_pays_as_little') }}</em>@endif
                                <form method="post" action="{{ $to('delete', ['price' => $step['id']]) }}">@csrf @method('delete')<button class="k-stairs__away" aria-label="{{ translate('take_this_price_away') }}" data-k-sure="{{ translate('take_this_price_away_question') }}"><x-k.icon name="close" :size="13" /></button></form>
                            </li>
                        @endforeach
                    </ol>
                </li>
            @empty
                <li><x-k.empty icon="search" :title="translate('no_price_for_this_product')" /></li>
            @endforelse
        </ul>
        {!! $products->links() !!}
    @endif

    <footer class="k-trade__sheet">
        <div><b>{{ translate('many_prices_at_once') }}</b><p>{{ translate('take_the_sheet_change_it_and_bring_it_back_an_emptied_price_goes_away') }}</p></div>
        <a class="k-btn k-btn--secondary" href="{{ $to('export') }}"><x-k.icon name="download" :size="16" /> {{ translate('take_the_sheet') }}</a>
        <form method="post" action="{{ $to('import') }}" enctype="multipart/form-data">@csrf<label class="visually-hidden" for="sheet">{{ translate('sheet') }}</label><input class="form-control" type="file" data-picture="wholesale_sheet" id="sheet" name="sheet" accept=".csv,.xlsx" required><button class="k-btn k-btn--secondary"><x-k.icon name="upload" :size="16" /> {{ translate('bring_the_sheet') }}</button><x-media-guide for="wholesale_sheet" /></form>
    </footer>
</x-k.pane>
