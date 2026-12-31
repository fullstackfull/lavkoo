{{-- What came of each part of a page. Each figure stands on a bar that is as long as its share of those who saw the part, so a row narrows from the look to the order. --}}
@php
    use App\Services\Analytics\WayToTheBasket;

    $parts = $data['parts'];
    $first = collect($parts)->first(static fn (array $part): bool => $part['orders'] > 0);
    $steps = ['clicked' => 'clicked_in_it', 'added' => 'put_something_in_the_basket', 'buyers' => 'buyers'];
    $share = static fn (int $people, int $seen): ?float => $seen > 0 && $people <= $seen ? round(100 * $people / $seen, 1) : null;
@endphp
@if (!$data['is_followed'])
    <x-k.word>{{ translate('products_are_not_followed_from_the_part_they_were_taken_from_so_only_who_saw_a_part_is_counted') }}
        <a href="{{ route('admin.analytics.section', ['section' => 'settings']) }}#{{ WayToTheBasket::SWITCH }}">{{ translate('switch_it_on_in_the_settings') }}</a></x-k.word>
@endif
@if ($parts === [])
    <section class="k-pane"><x-k.empty scene="shelf" :title="translate('no_part_of_a_page_was_seen_in_this_period')" :text="translate('only_visitors_who_may_be_measured_are_counted')" /></section>
@else
    @if ($first)
        <section class="k-pane k-wall k-parts__first">
            <header class="k-wall__head">
                <b class="k-wall__answer k-num">{{ number_format($first['orders']) }}</b>
                <p><strong>{{ translate('orders_hold_a_product_that_was_taken_from') }}: <bdi>{{ $first['title'] ?? $first['name'] }}</bdi>@if ($first['page']) <small>{{ $first['page'] }}</small>@endif</strong>
                    <span class="k-parts__sums">@foreach ($first['taken'] as $code => $sum)<bdi dir="ltr" class="k-num">{{ amountWithCode(amount: $sum, currencyCode: $code) }}</bdi>@endforeach</span></p>
            </header>
        </section>
    @endif
    <section class="k-pane k-parts" data-k-few aria-label="{{ translate('parts_of_the_pages') }}">
        <div class="k-parts__scroll">
            <table>
                <thead><tr><th scope="col">{{ translate('part_of_the_page') }}</th><th scope="col">{{ translate('visitors_who_saw_it') }}</th>@foreach ($steps as $heading)<th scope="col">{{ translate($heading) }}</th>@endforeach<th scope="col">{{ translate('pieces') }}</th><th scope="col">{{ translate('sold') }}</th></tr></thead>
                <tbody>
                @foreach ($parts as $part)
                    <tr @if ($loop->index >= 12) hidden @endif>
                        <th scope="row"><bdi>{{ $part['title'] ?? $part['name'] }}</bdi><small>{{ implode(isReadFromTheRight() ? '، ' : ', ', array_filter([$part['title'] === null ? null : $part['name'], $part['page']])) }}</small></th>
                        <td><span class="k-parts__step is-seen" style="--k-wide: {{ $part['seen'] ? 100 : 0 }}%"><b>{{ number_format($part['seen']) }}</b></span></td>
                        @foreach (array_keys($steps) as $step)
                            @php $of = $share($part[$step], $part['seen']); @endphp
                            <td><span class="k-parts__step" style="--k-wide: {{ $of ?? 0 }}%"><b>{{ number_format($part[$step]) }}</b>@if ($part[$step] && $of !== null)<small>{{ $of }}%</small>@endif</span></td>
                        @endforeach
                        <td>{{ $part['pieces'] ? number_format($part['pieces']) : '—' }}</td>
                        <td class="k-parts__sold">@forelse ($part['taken'] as $code => $sum)<bdi dir="ltr">{{ amountWithCode(amount: $sum, currencyCode: $code) }}</bdi>@empty —@endforelse</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if (count($parts) > 12)<button type="button" class="k-btn k-btn--ghost" data-k-few-more>{{ translate('show_all') }}: {{ count($parts) }}</button>@endif
        <p class="k-note">{{ translate('each_visitor_is_counted_once_and_an_order_that_was_cancelled_or_came_back_is_left_out') }} {{ translate('a_product_belongs_to_the_part_it_was_taken_from_last_within_a_day') }}</p>
    </section>
@endif
