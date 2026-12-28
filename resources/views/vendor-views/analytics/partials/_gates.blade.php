{{-- The way through the shop: a stream as wide as the times a product was looked at, narrower where it went into the basket, and narrower again where it was bought. --}}
@php
    $summary = $data['summary'];
    $gates = [
        ['views', translate('looked_at_a_product'), $summary['product_views'], 'eye'],
        ['basket', translate('added_to_cart'), $summary['cart_adds'], 'bag'],
        ['bought', translate('orders'), $summary['orders'], 'check'],
    ];
    $most = max(1, ...array_column($gates, 2));
    $wide = static fn (int $many): float => $many > 0 ? max(2, round($many / $most * 100, 2)) : 0;
@endphp
<section class="k-pane k-night k-gates">
    <header>
        <p>{{ translate('visitors') }}: <b class="k-num">{{ number_format($summary['visitors']) }}</b></p>
        <p>{{ translate('visits') }}: <b class="k-num">{{ number_format($summary['sessions']) }}</b></p>
        <time>{{ $days }}</time>
    </header>
    <ol>
        @foreach ($gates as $place => [$name, $words, $many, $icon])
            @php
                $before = $gates[$place - 1][2] ?? null;
                $next = $gates[$place + 1][2] ?? $many;
            @endphp
            <li class="is-{{ $name }}" style="--k-in: {{ $wide($many) }}; --k-out: {{ $wide($next) }}">
                <div class="k-gates__said"><b class="k-num" data-k-count="{{ $many }}">{{ number_format($many) }}</b><span>{{ $words }}</span></div>
                <span class="k-gates__field" aria-hidden="true"><i></i></span>
                <p class="k-gates__part">@if ($before) {{ translate($place === 1 ? 'of_a_hundred_looks' : 'of_a_hundred_baskets') }}: <b class="k-num">{{ round($many / $before * 100, 1) }}</b>@endif</p>
            </li>
        @endforeach
        <li class="is-money">
            <span class="k-gates__coin" aria-hidden="true"><x-k.icon name="wallet" :size="30" /></span>
            <div>@foreach ($data['earned'] ?: ['' => []] as $code => $earned)<b>{{ $code === '' ? amountOfEach([$code => $earned], 'revenue') : amountWithCode($earned['revenue'], $code) }}</b>@endforeach<span>{{ translate('revenue') }}</span></div>
        </li>
    </ol>
</section>
<p class="k-note k-gates__note"><span>{{ translate('these_are_your_products_only_bot_and_staff_traffic_is_excluded_as_it_is_everywhere_else_in_analytics') }}.</span> @if ($window->includesToday())<span>{{ translate('includes_today_live') }}.</span>@endif</p>
