{{-- Every day or month of the period, one line for each currency it was earned in, and the paper of that line. --}}
@php
    use App\Services\Reports\PlaceInWords;

    $place = [];
    $mostOf = $inhouse_earn->groupBy(static fn (array $earning): string => $money::keyOf($earning))->map(static fn ($lines): float => (float) $lines->max(static fn (array $line): float => abs((float) $line['total_earning'])));
    $amounts = ['in_house_earning', 'commission_earning', 'earn_from_shipping', 'deliveryman_incentive', 'discount_given', 'vat_tax', 'refund_given', 'total_earning'];
    $isStill = static fn (array $earning): bool => collect($amounts)->every(static fn (string $amount): bool => (float) $earning[$amount] === 0.0);
@endphp
<section class="k-lines-of" data-k-lines>
    <header class="k-pane__head">
        <h2 class="k-title">{{ translate('earnings_line_by_line') }}</h2>
        <button type="button" class="k-btn k-btn--secondary k-btn--small" data-k-still-lines aria-pressed="false" hidden>{{ translate('show_the_times_without_earnings') }} <b class="k-num" data-k-still-count></b></button>
    </header>
    <div class="k-table-wrap">
        <table id="datatable" class="k-table k-table--folds k-lines-table">
            <thead>
            <tr>
                <th class="k-cell--sl">{{ translate('SL') }}</th>
                <th>{{ translate('duration') }}</th>
                <th class="k-table__num">{{ translate('in-House_Earning') }}</th>
                <th class="k-table__num">{{ translate('commission_Earning') }}</th>
                <th class="k-table__num">{{ translate('earn_From_Shipping') }}</th>
                <th class="k-table__num">{{ translate('deliveryman_incentive') }}</th>
                <th class="k-table__num">{{ translate('discount_Given') }}</th>
                <th class="k-table__num">{{ translate('VAT/TAX') }}</th>
                <th class="k-table__num">{{ translate('refund_Given') }}</th>
                <th class="k-table__num">{{ translate('total_Earning') }}</th>
                <th><span class="visually-hidden">{{ translate('action') }}</span></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($inhouse_earn as $key => $earning)
                @php
                    $countedIn = $money::keyOf($earning);
                    $marks = $money->marks($earning);
                    $line = $place[$countedIn] = ($place[$countedIn] ?? 0) + 1;
                    $share = ($mostOf[$countedIn] ?? 0) > 0 ? round(abs((float) $earning['total_earning']) / $mostOf[$countedIn] * 100, 1) : 0;
                @endphp
                <tr {{ $marks }} @if ($isStill($earning)) data-k-still @endif @if (mb_strlen(orderMoney(order: $earning, amount: $earning['total_earning'])) > 13) data-k-long @endif style="--k-share: {{ $share }}">
                    <td class="k-cell--sl">{{ $line }}</td>
                    <td class="k-cell--place">{{ PlaceInWords::of(place: $earning['duration']) }}</td>
                    <td class="k-table__num" @if (!(float) $earning['in_house_earning']) data-k-nothing @endif>{{ orderMoney(order: $earning, amount: $earning['in_house_earning']) }}</td>
                    <td class="k-table__num" @if (!(float) $earning['commission_earning']) data-k-nothing @endif>{{ orderMoney(order: $earning, amount: $earning['commission_earning']) }}</td>
                    <td class="k-table__num" @if (!(float) $earning['earn_from_shipping']) data-k-nothing @endif>{{ orderMoney(order: $earning, amount: $earning['earn_from_shipping']) }}</td>
                    <td class="k-table__num" @if (!(float) $earning['deliveryman_incentive']) data-k-nothing @endif>{{ orderMoney(order: $earning, amount: $earning['deliveryman_incentive']) }}</td>
                    <td class="k-table__num" @if (!(float) $earning['discount_given']) data-k-nothing @endif>{{ orderMoney(order: $earning, amount: $earning['discount_given']) }}</td>
                    <td class="k-table__num" @if (!(float) $earning['vat_tax']) data-k-nothing @endif>{{ orderMoney(order: $earning, amount: $earning['vat_tax']) }}</td>
                    <td class="k-table__num" @if (!(float) $earning['refund_given']) data-k-nothing @endif>{{ orderMoney(order: $earning, amount: $earning['refund_given']) }}</td>
                    <td class="k-table__num k-cell--sum">{{orderMoney(order: $earning, amount: $earning['total_earning']) }}</td>
                    <td class="k-cell--do">
                        <form action="{{ route('admin.report.admin-earning-duration-download-pdf') }}" method="post">
                            @csrf
                            @if($earning['currency_code'] ?? null)<input type="hidden" name="currency_code" value="{{ $earning['currency_code'] }}"><input type="hidden" name="currency_rate" value="{{ $earning['currency_rate'] }}">@endif<input type="hidden" name="duration" value="{{ $earning['duration']}}">
                            <input type="hidden" name="inhouse_earning" value="{{ $earning['in_house_earning'] }}">
                            <input type="hidden" name="admin_commission" value="{{ $earning['commission_earning'] }}">
                            <input type="hidden" name="shipping_earn" value="{{ $earning['earn_from_shipping'] }}">
                            <input type="hidden" name="discount_given" value="{{ $earning['discount_given'] }}">
                            <input type="hidden" name="total_tax" value="{{ $earning['vat_tax'] }}">
                            <input type="hidden" name="refund_given" value="{{ $earning['refund_given']}}">
                            <input type="hidden" name="deliveryman_incentive" value="{{ $earning['deliveryman_incentive'] }}">
                            <input type="hidden" name="total_earning" value="{{$earning['total_earning'] }}">
                            <button type="submit" class="k-round k-round--small" aria-label="{{ translate('download') }}" data-k-tip="{{ translate('download') }}"><x-k.icon name="file-text" :size="17" /><span class="k-paper-of__word" aria-hidden="true">{{ translate('download') }}</span></button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if (count($inhouse_earn) == 0)
        <x-k.empty scene="receipt" :title="translate('nothing_was_earned_in_this_period')" :text="translate('choose_a_longer_period_to_see_more')" />
    @endif
</section>
