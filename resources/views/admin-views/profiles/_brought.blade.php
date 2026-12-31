{{-- What the links and coupons of one person brought, on one stage. Pass $figures, $days and $address, the page that is asked again for another time. A figure too
     small to be shown to them stands as "fewer than". --}}
@php
    use App\Services\Profiles\Credit\CreditFigures;

    $__say = static fn (int|string|null $figure): string => match (true) {
        $figure === null => translate('nobody_counts_them'),
        $figure === 'kept' => translate('kept_back'),
        $figure === 'few' => translate('fewer_than') . ' ' . $figures['least'],
        default => number_format($figure),
    };
    $__parts = $figures['by'] ?? null;
@endphp
<section class="k-pane k-night k-stage k-brought" aria-label="{{ translate('what_came_of_it') }}">
    <nav class="k-segments k-brought__time" data-k-segments aria-label="{{ translate('for_which_time') }}">
        @foreach (CreditFigures::PERIODS as $period)<a href="{{ $address }}?days={{ $period }}" @if ($period === $days) aria-current="page" @endif>{{ countOf(of: 'day', count: $period) }}</a>@endforeach
    </nav>
    <div class="k-brought__most">
        <span>{{ translate('orders_that_came_by_it') }}</span>
        <b @class(['k-num' => $figures['orders'] !== 'few', 'is-words' => $figures['orders'] === 'few'])>{{ $__say($figures['orders']) }}</b>
        @if ($__parts && $figures['orders'])
            <i class="k-brought__parts" style="--part: {{ round($__parts['link'] / $figures['orders'] * 100, 2) }}%" aria-hidden="true"></i>
            <small><span>{{ translate('by_a_link') }}: <bdi>{{ number_format($__parts['link']) }}</bdi></span><span class="is-other">{{ translate('by_a_coupon') }}: <bdi>{{ number_format($__parts['code']) }}</bdi></span></small>
        @endif
    </div>
    <dl class="k-brought__beside">
        <div>
            <dt>{{ translate('paid_for_the_products') }}</dt>
            @forelse ($figures['sales'] as $sale)<dd class="k-num">{{ orderMoney(order: $sale, amount: $sale['amount']) }}</dd>@empty<dd class="is-words">{{ $figures['orders'] === 0 ? translate('nothing_yet') : translate('shown_from') . ' ' . countOf(of: 'order', count: $figures['least'] ?? 1) }}</dd>@endforelse
        </div>
        <div><dt>{{ translate('times_a_link_was_opened') }}</dt><dd @class(['k-num' => is_int($figures['openings']), 'is-words' => !is_int($figures['openings'])])>{{ $__say($figures['openings']) }}</dd></div>
        @isset($figures['lost'])<div><dt>{{ translate('cancelled_or_given_back_not_counted_here') }}</dt><dd class="k-num">{{ number_format($figures['lost']) }}</dd></div>@endisset
    </dl>
    <p class="k-brought__since">
        @if ($figures['since']){{ translate('counted_since') }} <bdi>{{ dateForItsReaders($figures['since'], 'j F Y') }}</bdi>. @else{{ translate('counting_begins_with_the_first_link_or_coupon') }} @endif
        {{ translate('the_sum_is_without_delivery_and_tax_and_openings_are_only_of_visitors_who_agreed_to_be_counted') }}
    </p>
</section>
