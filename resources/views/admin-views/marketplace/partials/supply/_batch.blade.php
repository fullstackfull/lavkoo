@php
    $one = $goods[$b->product_id] ?? null;
    $expired = $b->isExpired();
    $days = $b->expiry_date ? (int) now()->startOfDay()->diffInDays($b->expiry_date->copy()->startOfDay(), true) : null;
    $level = $b->initial_quantity > 0 ? min(1, max(0, $b->quantity / $b->initial_quantity)) : ($b->quantity > 0 ? 1 : 0);
@endphp
<li class="k-vial">
    <div class="k-vial__glass" aria-hidden="true">
        <svg viewBox="0 0 76 118" width="76" height="118">
            <path class="k-vial__cap" d="M27 3h22q3 0 3 3v15H24V6q0-3 3-3Z" /><path class="k-vial__neck" d="M29 21h18v9H29Z" />
            <path class="k-vial__body" d="M8 48q0-16 16-18h28q16 2 16 18v57q0 11-11 11H19q-11 0-11-11Z" />
            <clipPath id="vial-{{ $b->id }}"><path d="M11 48q0-13 13-15h28q13 2 13 15v56q0 9-9 9H20q-9 0-9-9Z" /></clipPath>
            <rect class="k-vial__inside" clip-path="url(#vial-{{ $b->id }})" x="8" y="{{ round(113 - 80 * $level, 1) }}" width="60" height="{{ round(80 * $level + 3, 1) }}" />
        </svg>
        <img src="{{ $one['picture'] ?? '' }}" alt="" loading="lazy" width="40" height="40">
    </div>
    <div class="k-vial__said">
        @if ($b->expiry_date)
            <strong class="k-vial__day">{{ dateForItsReaders($b->expiry_date, 'j M Y') }}</strong>
            @if ($expired && $b->status === 'active')
                <span class="k-vial__left">{{ translate('expired_days_ago') }}: <b class="k-num">{{ number_format($days) }}</b></span>
            @elseif ($b->status === 'active' && $days <= 400)
                <span class="k-vial__left">{{ translate('days_left') }}: <b class="k-num">{{ number_format($days) }}</b></span>
            @endif
        @else
            <strong class="k-vial__day">{{ translate('no_day_written') }}</strong>
        @endif
        <span class="k-vial__name"><bdi>{{ $one['name'] ?? '#' . $b->product_id }}</bdi></span>
        <span class="k-vial__more">
            @if ($b->batch_number)<span>{{ translate('batch') }}: <bdi class="k-num">{{ $b->batch_number }}</bdi></span>@endif
            <span>{{ translate('units') }}: <b class="k-num">{{ number_format($b->quantity) }}</b>@if ($b->initial_quantity > $b->quantity) {{ lcfirst(translate('of')) }} <span class="k-num">{{ number_format($b->initial_quantity) }}</span>@endif</span>
        </span>
        @if ($follows && $b->warehouse_id && $warehouses->count() > 1)<span class="k-vial__note"><bdi>{{ $warehouses[$b->warehouse_id] ?? '' }}</bdi></span>@endif
        @if ($b->variant)<span class="k-vial__note"><bdi>{{ $b->variant }}</bdi></span>@endif
        @if ($b->note)<span class="k-vial__note"><bdi>{{ $b->note }}</bdi></span>@endif
        @if ($b->status === 'active' && $b->quantity > 0)
            <form action="{{ route('admin.marketplace.batches.write-off', $b->id) }}" method="post">
                @csrf
                @include('admin-views.marketplace.partials.supply._which-kind', ['kinds' => $b->variant ? [] : ($one['kinds'] ?? [])])
                <button @class(['k-btn k-btn--sm', 'k-btn--primary' => $expired, 'k-btn--secondary' => ! $expired]) data-k-sure="{{ translate('take_these_units_out_of_the_stock') }}: {{ number_format($b->quantity) }}">{{ translate('write_off') }}</button>
            </form>
        @endif
        @if ($follows && !$b->isUnnamed())
            <a class="k-link" href="{{ route('admin.marketplace.batches.show', $b->id) }}">{{ translate($b->status === 'recalled' ? 'who_has_it' : 'its_orders') }}</a>
        @endif
    </div>
</li>
