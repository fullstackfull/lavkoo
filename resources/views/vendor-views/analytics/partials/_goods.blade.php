{{-- Each product with how often it was looked at, and lit in the same bar how often it went into a basket. --}}
@php($most = max(1, ...array_map(static fn (object $line): int => (int) $line->views, $data['products'] ?: [(object) ['views' => 0]])))
<x-k.pane class="k-looked-at" :title="translate('your_products')">
    @if ($data['products'] === [])
        <x-k.empty scene="shelf" :title="translate('no_product_activity_yet')" :text="translate('once_customers_start_viewing_your_products_they_appear_here_with_how_many_reached_a_cart')" />
    @else
        <div class="k-table-wrap"><table class="k-table k-table--folds k-lines-table">
            <thead><tr>
                <th>{{ translate('product') }}</th>
                <th class="k-table__num">{{ translate('visitors') }}</th>
                <th class="k-table__num">{{ translate('views') }}</th>
                <th class="k-table__num">{{ translate('added_to_cart') }}</th>
                <th class="k-table__num">{{ translate('view_to_cart') }}</th>
            </tr></thead>
            <tbody>
            @foreach ($data['products'] as $line)
                @php($product = $goods[(int) $line->entity_id] ?? null)
                <tr style="--k-share: {{ round($line->views / $most * 100, 1) }}; --k-part: {{ $line->views > 0 ? round(min(1, $line->cart_adds / $line->views) * 100, 1) : 0 }}">
                    <td class="k-cell--place">
                        @if ($product)
                            <a class="k-line-thing" @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{ route('vendor.products.view', [$product->id]) }}" @endif title="{{ $product->nameForItsReader() }}"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy"><span dir="auto">{{ $product->nameForItsReader() }}</span></a>
                        @else
                            <span class="k-quiet">{{ translate('a_product_you_no_longer_have') }}: <span class="k-num">{{ $line->entity_id }}</span></span>
                        @endif
                        <i class="k-looked-at__bar" aria-hidden="true"></i>
                    </td>
                    <td class="k-table__num">{{ number_format($line->visitors) }}</td>
                    <td class="k-table__num">{{ number_format($line->views) }}</td>
                    <td class="k-table__num" @if (!(int) $line->cart_adds) data-k-nothing @endif>{{ number_format($line->cart_adds) }}</td>
                    <td class="k-table__num">{{ $line->views > 0 ? percentInFigures(figure: round(100 * $line->cart_adds / $line->views, 1)) : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</x-k.pane>
