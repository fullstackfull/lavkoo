{{-- What was looked at, as the shop's own window: the goods that were looked at most stand in it, and under each how many of those who saw it put it into their cart. --}}
@php
    use App\Utils\Helpers;

    $mayOpenGoods = Helpers::module_permission_check('catalog');
    $goods = collect($data['products']['rows'] ?? [])->where('deleted', false)->sortByDesc('pageviews')->values();
    $shown = $goods->take(5);
    $most = max(1, (int) $shown->max('pageviews'));
@endphp
<section class="k-pane k-night k-stage k-window" aria-label="{{ translate('products') }}">
    @if ($shown->isEmpty())
        @include('admin-views.analytics.sections._empty', ['state' => $data['products']['state'] ?? 'no_traffic'])
    @else
        <ol class="k-window__shelf">
            @foreach ($shown as $good)
                @php($taken = $good['sessions'] > 0 ? round(100 * min($good['cart_adds'], $good['sessions']) / $good['sessions'], 1) : null)
                <li style="--k-tall: {{ round($good['pageviews'] / $most, 3) }}; --k-turn: {{ $loop->index }}">
                    <a @if ($mayOpenGoods) href="{{ route('admin.products.view', ['addedBy' => $good['sold_by'], 'id' => $good['key']]) }}" @endif>
                        <span class="k-window__good"><img src="{{ $good['picture'] }}" alt="" loading="lazy"></span>
                        <span class="k-window__card">
                            <b class="k-num">{{ number_format($good['pageviews']) }}</b>
                            <strong><bdi>{{ $good['name'] }}</bdi></strong>
                            <small>{{ translate('into_the_cart') }}: <span class="k-num">{{ number_format($good['cart_adds']) }}</span>@if ($taken) (<span class="k-num">{{ percentInFigures(figure: $taken) }}</span>)@endif</small>
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>
        <p class="k-note">{{ translate('the_large_figure_is_how_often_a_product_was_looked_at') }}</p>
    @endif
</section>
@include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['products'], 'title' => translate('products'), 'label' => translate('product'), 'dimension' => 'product', 'counts' => 'pageviews', 'showCarts' => true, 'showEngagement' => false, 'showOrders' => false, 'showRevenue' => false])
<div class="k-visits__two is-even">
    @foreach ([['categories', translate('categories'), translate('category'), 'category'], ['brands', translate('brands'), translate('brand'), 'brand']] as [$part, $title, $called, $dimension])
        @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data[$part], 'title' => $title, 'label' => $called, 'dimension' => $dimension, 'first' => 6, 'showEngagement' => false, 'showOrders' => false, 'showRevenue' => false])
    @endforeach
</div>
<div class="k-visits__two is-even">
    @foreach ([['banners', translate('banner_clicks'), translate('banner'), 'banner'], ['sections', translate('parts_of_the_pages_that_were_seen'), translate('part_of_a_page'), 'theme_section']] as [$part, $title, $called, $dimension])
        @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data[$part], 'title' => $title, 'label' => $called, 'dimension' => $dimension, 'first' => 6, 'counts' => 'events', 'showEngagement' => false, 'showOrders' => false, 'showRevenue' => false])
    @endforeach
</div>
