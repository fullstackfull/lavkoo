{{-- How the shelves stand: how many goods there are, how many run low and how many are gone; and the bottles that run dry next, each filled as far as its stock goes. --}}
@php
    $stands = [
        ['inStock', translate('in-Stock'), 'var(--p-em)'], ['soonOut', translate('soon_Stock_Out'), 'var(--p-sand)'], ['out', translate('out_of_Stock'), 'var(--p-fall)'],
    ];
    $goods = $shelves['inStock'] + $shelves['soonOut'] + $shelves['out'];
@endphp
<section class="k-pane k-night k-stage k-levels-stage">
    <div class="k-goods-stage__words">
        <div class="k-lead">
            <h2 class="k-lead__name">{{ translate('total_Products') }}</h2>
            <b class="k-lead__value" data-k-count="{{ $goods }}">{{ number_format($goods) }}</b>
        </div>
        <div class="k-parts-of">
            <div class="k-parts-of__bar" aria-hidden="true">@foreach ($stands as [$name, $words, $colour])@if ($shelves[$name] > 0)<i style="--k-part: {{ $shelves[$name] }}; --p-key: {{ $colour }}"></i>@endif @endforeach</div>
            <ul>@foreach ($stands as [$name, $words, $colour])<li><i class="k-key" style="--p-key: {{ $colour }}"></i>{{ $words }}: <b class="k-num">{{ number_format($shelves[$name]) }}</b></li>@endforeach</ul>
        </div>
    </div>
    @if ($shelves['next']->isNotEmpty())
        <h3 class="k-levels-stage__next">{{ translate('what_runs_out_next') }}</h3>
        <ol class="k-levels" style="--k-many: {{ $shelves['next']->count() }}">
            @foreach ($shelves['next'] as ['product' => $product, 'level' => $level])
                <li>
                    <a href="{{ route('admin.products.view', ['addedBy' => $product['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $product['id']]) }}" data-k-tip="{{ $product->nameForItsReader() }}" data-k-tip-note="{{ translate('current_Stock') }}: {{ number_format($product['current_stock']) }}">
                        <span class="k-levels__place"><x-k.scene name="bottle_level" :height="168" :drivenBy="$level" /></span>
                        <b class="k-num">{{ number_format($product['current_stock']) }}</b>
                        <span class="k-heaviest__name" dir="auto">{{ $product->nameForItsReader() }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    @else
        <x-k.empty scene="shelf" :title="translate($goods ? 'nothing_is_about_to_run_out' : 'no_product_found')" />
    @endif
</section>
