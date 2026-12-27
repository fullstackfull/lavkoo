{{-- What was sold: the best sellers as photographs, the stock as bottles on a shelf, the categories as niches. --}}
<section class="k-span-7 k-desk__best" data-k-from="goods" aria-labelledby="k-best-title">
    <header class="k-pane__head">
        <h2 class="k-title" id="k-best-title">{{ translate('best_selling') }}</h2>
        <span class="k-note" data-k-say="period"></span>
        @if ($mayReadStock)<a class="k-round k-pane__more" href="{{ route('admin.products.list', ['type' => 'in-house', 'filter_sort_by' => 'best-selling']) }}" aria-label="{{ translate('View_All') }}"><x-k.icon name="arrow-out" :size="17" :directional="true" /></a>@endif
    </header>
    <div class="k-tiles" id="k-desk-best">@for ($tile = 0; $tile < 6; $tile++)<span class="k-tile k-ghost"></span>@endfor</div>
</section>
@if ($mayReadStock)
    <section class="k-desk__shelf" id="k-desk-shelf-part" data-k-from="goods" aria-labelledby="k-shelf-title">
        <header class="k-pane__head">
            <h2 class="k-title" id="k-shelf-title">{{ translate('stock') }}</h2>
            <span class="k-note" data-k-say="bottle"></span>
            <a class="k-round k-pane__more" href="{{ route('admin.products.stock-limit-list', ['in_house']) }}" aria-label="{{ translate('Limited_stock') }}"><x-k.icon name="arrow-out" :size="17" :directional="true" /></a>
        </header>
        <div id="k-desk-shelf"></div>
    </section>
@endif
<x-k.pane class="k-desk__niches" :title="translate('best_selling_categories')" data-k-from="goods">
    <x-slot:beside><span class="k-note">{{ translate('units_sold') }}: <b class="k-num" data-k-figure="units"></b></span></x-slot:beside>
    <ol class="k-niches is-waiting" id="k-desk-niches"></ol>
</x-k.pane>
