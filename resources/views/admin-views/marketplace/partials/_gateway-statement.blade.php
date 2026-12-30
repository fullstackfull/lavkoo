{{-- The statement of a gateway beside what the shop recorded. Expects $gateways, and $statement: what App\Services\Payments\PaymentCases::compare() found, or null. --}}
@php
    use App\Services\Payments\GatewayStatementCheck;
    use App\Services\Storefront\StorefrontCurrency;

    $most = 200;
    $written = static fn (int $minor, string $currency): string => amountWithCode($minor / 10 ** app(StorefrontCurrency::class)->decimalsOf($currency), $currency);
@endphp
<section aria-labelledby="gateway-statement-title" class="mt-5" id="gateway-statement">
    <header class="k-pane__head mb-2">
        <h2 class="k-title" id="gateway-statement-title">{{ translate('the_statement_of_a_gateway') }}</h2>
        <span class="k-note">{{ translate('it_is_read_and_compared_and_nothing_is_written') }}</span>
    </header>
    <form class="k-fields" method="post" enctype="multipart/form-data" action="{{ route('admin.marketplace.reconciliation.payments.statement') }}">
        @csrf
        <x-k.field :label="translate('gateway')" for="statement-gateway" :error="$errors->first('gateway')">
            <select class="form-control" id="statement-gateway" name="gateway" required>
                @foreach ($gateways as $gateway => $name)<option value="{{ $gateway }}" @selected(old('gateway', $statement['gateway'] ?? null) === $gateway)>{{ $name }}</option>@endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('from')" for="statement-from" :error="$errors->first('from')">
            <input class="form-control" type="date" id="statement-from" name="from" value="{{ old('from', $statement['from'] ?? now()->subMonth()->toDateString()) }}" required>
        </x-k.field>
        <x-k.field :label="translate('to')" for="statement-to" :error="$errors->first('to')">
            <input class="form-control" type="date" id="statement-to" name="to" value="{{ old('to', $statement['to'] ?? now()->toDateString()) }}" required>
        </x-k.field>
        <x-k.field :label="translate('the_file_of_the_gateway_csv')" for="statement-file" :error="$errors->first('statement')" :hint="translate('its_first_line_names_the_reference_the_amount_and_the_currency')">
            <input class="form-control" type="file" data-picture="gateway_statement" id="statement-file" name="statement" accept=".csv,text/csv" required>
            <x-media-guide for="gateway_statement" />
        </x-k.field>
        <div class="is-whole"><button class="k-btn k-btn--primary" type="submit">{{ translate('compare_them') }}</button></div>
    </form>

    @if ($statement !== null)
        <div class="mt-4" role="status">
            <div class="k-table-wrap">
                <table class="k-table k-table--folds">
                    <thead>
                        <tr>
                            <th>{{ translate('company') }}</th>
                            <th class="k-table__num">{{ translate('matched') }}</th>
                            <th class="k-table__num">{{ translate('the_gateway_says') }}</th>
                            <th class="k-table__num">{{ translate('the_shop_recorded') }}</th>
                            <th class="k-table__num">{{ translate('difference') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($statement['per_market'] as $row)
                            <tr>
                                <td class="k-cell--grows">{{ $row['company'] === GatewayStatementCheck::PLATFORM ? translate('the_shop_itself') : $row['company'] }} <span class="k-num">{{ $row['currency'] }}</span></td>
                                <td class="k-table__num"><span class="k-num" dir="ltr">{{ $row['matched'] }} / {{ $row['lines'] }}</span></td>
                                <td class="k-table__num"><span class="k-num">{{ $written($row['statement_minor'], $row['currency']) }}</span></td>
                                <td class="k-table__num"><span class="k-num">{{ $written($row['recorded_minor'], $row['currency']) }}</span></td>
                                <td class="k-table__num"><b class="k-num">{{ $written($row['statement_minor'] - $row['recorded_minor'], $row['currency']) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="5">{{ translate('nothing_to_compare_in_this_period') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($statement['not_read'] !== [])
                <h3 class="k-title mt-4">{{ translate('these_lines_were_not_compared') }} <span class="k-num">({{ number_format(count($statement['not_read'])) }})</span></h3>
                <p class="k-note">{{ translate('it_is_not_clear_what_their_amounts_mean_write_them_with_a_point_before_the_coins_and_compare_the_file_again') }}</p>
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('reference_at_the_provider') }}</th><th class="k-table__num">{{ translate('line') }}</th><th class="k-table__num">{{ translate('the_file_says') }}</th></tr></thead>
                        <tbody>
                            @foreach (array_slice($statement['not_read'], 0, $most) as $line)
                                <tr>
                                    <td class="k-cell--grows"><bdi class="k-num" dir="ltr">{{ $line['reference'] !== '' ? $line['reference'] : '—' }}</bdi></td>
                                    <td class="k-table__num"><span class="k-num">{{ $line['line'] }}</span></td>
                                    <td class="k-table__num"><bdi dir="ltr">{{ $line['written'] !== '' ? $line['written'] : '—' }}</bdi></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (count($statement['not_read']) > $most)<p class="k-note">{{ translate('only_the_first_of_them_are_shown') }}</p>@endif
            @endif

            @foreach ([
                'in_the_statement_only' => translate('the_gateway_took_it_and_the_shop_did_not_record_it'),
                'recorded_only' => translate('the_shop_recorded_it_and_the_statement_does_not_name_it'),
                'amount_differs' => translate('the_amounts_are_different'),
                'currency_differs' => translate('the_currencies_are_different'),
            ] as $kind => $words)
                @continue($statement[$kind] === [])
                <h3 class="k-title mt-4">{{ $words }} <span class="k-num">({{ number_format(count($statement[$kind])) }})</span></h3>
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead>
                            <tr>
                                <th>{{ translate('reference_at_the_provider') }}</th>
                                <th class="k-table__num">{{ translate('the_gateway_says') }}</th>
                                <th class="k-table__num">{{ translate('the_shop_recorded') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_slice($statement[$kind], 0, $most) as $line)
                                <tr>
                                    <td class="k-cell--grows"><span class="k-num" dir="ltr">{{ $line['reference'] !== '' ? $line['reference'] : '—' }}</span></td>
                                    <td class="k-table__num"><span class="k-num" dir="ltr">@if ($kind === 'recorded_only')—@elseif ($kind === 'currency_differs'){{ $line['statement'] }}@else{{ amountWithCode($line['statement'] ?? $line['amount'], $line['currency']) }}@endif</span></td>
                                    <td class="k-table__num"><span class="k-num" dir="ltr">@if ($kind === 'in_the_statement_only')—@elseif ($kind === 'currency_differs'){{ $line['recorded'] }}@else{{ amountWithCode($line['recorded'] ?? $line['amount'], $line['currency']) }}@endif</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (count($statement[$kind]) > $most)<p class="k-note">{{ translate('only_the_first_of_them_are_shown') }}</p>@endif
            @endforeach
        </div>
    @endif
</section>
