{{-- What the first products would cost, or how many of them there would be. Expects $rows, $count, $most, $refused, $what. --}}
@php
    use App\Models\ProductWork;

    $say = static fn (object $product, float|int $figure): string => $what === ProductWork::STOCK ? number_format($figure) : productMoney($product, $figure);
@endphp
@if ($refused > 0)
    <div class="k-word k-word--warning"><x-k.icon name="alert" :size="17" /><p>{{ strtr(translate(':count_of_them_cannot_be_changed_and_stay_as_they_are'), [':count' => number_format($refused)]) }}</p></div>
@endif
<table class="k-table k-in-bulk">
    <thead><tr><th class="k-cell--grows">{{ translate('product') }}</th><th class="k-table__num">{{ translate('now') }}</th><th class="k-table__num">{{ translate('after') }}</th></tr></thead>
    <tbody>
    @foreach ($rows as $row)
        @include('admin-views.product.in-bulk._rows', ['name' => $row['product']->nameForItsReader(), 'before' => $row['before'], 'after' => $row['after'], 'reason' => $row['reason'], 'say' => static fn (float|int $figure): string => $say($row['product'], $figure)])
    @endforeach
    </tbody>
</table>
@if ($count > count($rows))
    <p class="k-note">{{ strtr(translate('and_:count_more_in_the_same_way'), [':count' => number_format(min($count, $most) - count($rows))]) }}</p>
@endif
