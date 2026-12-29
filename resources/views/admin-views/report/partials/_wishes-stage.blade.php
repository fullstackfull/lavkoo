{{-- The hearts that wait: the goods the customers keep in their wish lists most, each picture in a locket whose size is how often it is wished for. --}}
<section class="k-pane k-night k-stage k-wishes-stage">
    <div class="k-goods-stage__words">
        <div class="k-lead">
            <h2 class="k-lead__name">{{ translate('total_in_Wishlist') }}</h2>
            <b class="k-lead__value" data-k-count="{{ $wished['wishes'] }}">{{ number_format($wished['wishes']) }}</b>
        </div>
        <dl class="k-street-stage__facts">
            <div><dt>{{ translate('wish_Listed_Products') }}</dt><dd class="k-num">{{ number_format($wished['goods']) }}</dd></div>
            <div><dt>{{ translate('wished_for_and_out_of_stock') }}</dt><dd @class(['k-num', 'k-is-out' => $wished['notToBeHad'] > 0])>{{ number_format($wished['notToBeHad']) }}</dd></div>
        </dl>
    </div>
    @if (count($wished['most']))
        <svg class="k-lockets__shape" width="0" height="0" aria-hidden="true" focusable="false"><clipPath id="k-heart" clipPathUnits="objectBoundingBox"><path d="M.5 .95C.2 .74 .02 .56 .02 .33 .02 .16 .14 .06 .28 .06c.1 0 .18 .05 .22 .14C.54 .11 .62 .06 .72 .06c.14 0 .26 .1 .26 .27 0 .23-.18 .41-.48 .62z"/></clipPath></svg>
        <ol class="k-lockets" style="--k-many: {{ count($wished['most']) }}" aria-label="{{ translate('what_is_wished_for_most') }}">
            @foreach ($wished['most'] as ['product' => $product, 'wishes' => $wishes, 'share' => $share])
                <li style="--k-big: {{ round(sqrt($share), 3) }}; --k-turn: {{ $loop->index }}">
                    <a href="{{ route('admin.products.view', ['addedBy' => $product['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $product['id']]) }}" data-k-tip="{{ $product->nameForItsReader() }}" data-k-tip-note="{{ translate('total_in_Wishlist') }}: {{ number_format($wishes) }}">
                        <span class="k-lockets__place"><span class="k-lockets__heart"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy"></span></span>
                        <b class="k-num">{{ number_format($wishes) }}</b>
                        <span class="k-heaviest__name" dir="auto">{{ $product->nameForItsReader() }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    @else
        <x-k.empty scene="heart" :title="translate('nothing_is_wished_for_yet')" />
    @endif
</section>
