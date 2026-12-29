{{-- When the products came into the shop: a crate for every place of the period, as high as what came. --}}
@php
    $came = array_map(intval(...), array_values((array) ($chart_data['total_product'] ?? [])));
    ['long_labels' => $places, 'marks' => $marks, 'labels' => $short] = $period->described();
    $marks = array_map(static fn (string $mark, string $brief): string => is_numeric($brief) ? $mark : $brief, $marks, $short);
    $most = max([1, ...$came]);
    $every = max(1, (int) ceil(count($came) / 5));
@endphp
<section class="k-came-in">
    <h2>{{ translate('products_you_added') }}</h2>
    @if (array_sum($came) > 0)
        <ol style="--k-many: {{ count($came) }}">
            @foreach ($came as $place => $many)
                <li style="--k-tall: {{ round($many / $most * 100, 1) }}" @if (!$many) data-k-nothing @endif data-k-tip="{{ $places[$place] ?? '' }}" data-k-tip-note="{{ translate('products') }}: {{ number_format($many) }}">
                    <span class="visually-hidden">{{ $places[$place] ?? '' }}: {{ number_format($many) }}</span><i aria-hidden="true"></i>@if ($place % $every === 0)<small aria-hidden="true">{{ $marks[$place] ?? '' }}</small>@endif
                </li>
            @endforeach
        </ol>
    @else
        <p class="k-came-in__none">{{ translate('no_product_was_added_in_this_period') }}</p>
    @endif
</section>
