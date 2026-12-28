{{-- How the goods of the shop stand: three bottles, full, low and empty, each with how many stand so. --}}
<ul class="k-shelf-counts">
    @foreach ([['inStock', translate('in_stock'), 1], ['soonOut', translate('soon_Stock_Out'), .28], ['out', translate('out_of_Stock'), 0]] as [$name, $words, $level])
        <li class="is-{{ ['inStock' => 'in', 'soonOut' => 'soon', 'out' => 'out'][$name] }}" style="--k-level: {{ $level }}">
            <i class="k-vial" aria-hidden="true"></i><b class="k-num">{{ number_format($shelves[$name]) }}</b><span>{{ $words }}</span>
        </li>
    @endforeach
</ul>
