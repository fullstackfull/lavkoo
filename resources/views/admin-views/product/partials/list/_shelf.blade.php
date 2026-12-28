{{-- How the goods of this list stand: enough, running low, sold out, hidden. Each stands on the shelf as the bottles it speaks of, and is the filter that shows them. Expects `shelf`, `atShelf` and `ofThisList`. --}}
@php
    use App\Services\Catalog\ProductShelf;

    $places = [
        ProductShelf::PLENTY => [translate('enough_on_the_shelf'), [['drop', .9, 'full'], ['square', .78, 'full'], ['round', .92, 'full']]],
        ProductShelf::LOW => [translate('running_low'), [['pump', .2, 'low'], ['jar', .3, 'low']]],
        ProductShelf::SOLD_OUT => [translate('out_of_stock'), [['square', 0, 'gone'], ['drop', 0, 'gone']]],
        ProductShelf::HIDDEN => [translate('hidden_from_customers'), [['round', .7, 'full'], ['drop', .8, 'full']]],
    ];
@endphp
<nav class="k-stand" aria-label="{{ translate('where_the_stock_stands') }}">
    @foreach ($places as $state => [$name, $bottles])
        <a @class(['k-stand__place', 'is-' . $state, 'is-none' => $shelf[$state] === 0]) @if ($atShelf === $state) aria-current="true" @endif
           href="{{ route('admin.products.list', $atShelf === $state ? $ofThisList : $ofThisList + ['shelf' => $state]) }}">
            <span class="k-stand__goods" aria-hidden="true">
                @foreach ($bottles as [$shape, $level, $look])
                    <i data-k-bottle="{{ $shape }}" data-k-level="{{ $level }}" data-k-state="{{ $look }}"></i>
                @endforeach
            </span>
            <span class="k-stand__said"><b class="k-num" data-k-count="{{ $shelf[$state] }}">{{ number_format($shelf[$state]) }}</b><span>{{ $name }}</span></span>
        </a>
    @endforeach
</nav>
