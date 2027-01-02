@php
    use App\Services\Odoo\Channels\Bank\BankReader;
    use App\Services\Odoo\Channels\InWords;
    use App\Services\Odoo\Channels\MovementKind;

    $here = route('admin.accounting.odoo.settlements.bank.account', $account->id);
    $names = $files->first()?->names_of_columns ?? [];
@endphp
@extends('layouts.admin.app')

@section('title', $account->name)

@section('content')
    <x-k.area name="settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="$account->name" :subtitle="translate('each_amount_is_used_once')" :back="route('admin.accounting.odoo.settlements.bank.index')" :back-label="translate('lines_of_the_bank')">
            <x-slot:actions><x-k.button variant="primary" icon="upload" data-k-make>{{ translate('bring_a_file_of_the_bank') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        <x-k.maker :open="$errors->has('sheet') || $errors->has('from') || $errors->has('until')">
            <form class="k-pane k-sheet k-settle__new" method="POST" action="{{ route('admin.accounting.odoo.settlements.bank.take', $account->id) }}" enctype="multipart/form-data">
                @csrf
                <div class="k-fields">
                    <x-k.field class="is-whole" :label="translate('file_of_the_bank')" for="k-bank-file" :error="$errors->first('sheet')" required>
                        <input class="form-control" type="file" data-picture="bank_statement" id="k-bank-file" name="sheet" accept=".csv,.xlsx" required>
                        <x-media-guide for="bank_statement" />
                    </x-k.field>
                    <x-k.field :label="translate('from_day')" for="k-bank-from" :error="$errors->first('from')" :hint="translate('the_days_the_file_covers_also_those_without_a_line')"><input class="form-control" type="date" id="k-bank-from" name="from" value="{{ old('from') }}"></x-k.field>
                    <x-k.field :label="translate('until_day')" for="k-bank-until" :error="$errors->first('until')"><input class="form-control" type="date" id="k-bank-until" name="until" value="{{ old('until') }}"></x-k.field>
                    <details class="is-whole k-settle__names" @if ($errors->has('sheet') || $names !== []) open @endif>
                        <summary>{{ translate('what_this_source_calls_its_columns') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                        <div class="k-fields">
                            @foreach (BankReader::COLUMNS as $field => $usual)
                                <x-k.field :label="InWords::column($field)" for="k-bank-column-{{ $field }}" :hint="$usual[0]"><input class="form-control" type="text" id="k-bank-column-{{ $field }}" name="names[{{ $field }}]" maxlength="100" value="{{ old('names.' . $field, $names[$field] ?? '') }}"></x-k.field>
                            @endforeach
                        </div>
                    </details>
                </div>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('take_the_lines') }}</button>
            </form>
        </x-k.maker>

        <div class="k-settle__sides {{ $chosen ? 'is-chosen' : '' }}">
            <section>
                @if ($lines->isEmpty())
                    <x-k.empty scene="rings" :title="translate('no_line_of_it_was_read_yet')" />
                @else
                    <div class="k-table-wrap">
                        <table class="k-table k-table--folds">
                            <thead><tr><th>{{ translate('day') }}</th><th>{{ translate('what_the_bank_wrote') }}</th><th class="k-table__num">{{ translate('amount') }}</th><th class="k-table__num">{{ translate('not_used_yet') }}</th><th>{{ translate('it_paid') }}</th></tr></thead>
                            <tbody>
                                @foreach ($lines as $line)
                                    <tr @class(['is-chosen' => $chosen?->id === $line->id])>
                                        <td data-label="{{ translate('day') }}">{{ dateForItsReaders($line->booked_on, 'j M Y') }}</td>
                                        <td class="k-cell--grows"><a href="{{ $here }}?line={{ $line->id }}#k-line"><bdi>{{ trim($line->reference . ' ' . $line->description) ?: '—' }}</bdi></a></td>
                                        <td class="k-table__num" data-label="{{ translate('amount') }}"><b class="k-num" dir="ltr">{{ amountWithCode($line->amount, $line->currency) }}</b></td>
                                        <td class="k-table__num" data-label="{{ translate('not_used_yet') }}"><span class="k-num" dir="ltr">{{ amountWithCode($left[$line->id]->toStorage(), $line->currency) }}</span></td>
                                        <td>
                                            @if ($line->may_repeat)<x-k.badge tone="warning">{{ translate('it_may_be_here_twice') }}</x-k.badge>@endif
                                            @if ($line->reversed_by_id)<x-k.badge>{{ translate('the_bank_took_it_back') }}</x-k.badge>@endif
                                            @foreach ($line->uses as $use)
                                                <form class="k-settle__use" method="POST" action="{{ route('admin.accounting.odoo.settlements.bank.take-back', $use->id) }}">
                                                    @csrf
                                                    <bdi>{{ $use->payout?->reference ?? $use->carrierTransfer?->nameOfIt() ?? $use->fee_kind?->inWords() }}</bdi> <span class="k-num" dir="ltr">{{ amountWithCode($use->settled, $use->settled_currency) }}</span>
                                                    @if ((float) $use->bank_fee != 0.0)<small>{{ translate('fee_of_the_bank') }} <span class="k-num" dir="ltr">{{ amountWithCode($use->bank_fee, $line->currency) }}</span></small>@endif
                                                    @if ($use->exchange_difference !== null)<small>{{ translate('difference_of_the_exchange') }} <span class="k-num" dir="ltr">{{ amountWithCode($use->exchange_difference, $line->currency) }}</span></small>@endif
                                                    <button class="k-round" type="submit" aria-label="{{ translate('take_back_what_was_written') }}" data-k-tip="{{ translate('take_back_what_was_written') }}"><x-k.icon name="undo" :size="15" /></button>
                                                </form>
                                            @endforeach
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $lines->links() }}
                @endif
            </section>

            @if ($chosen)
                <aside class="k-settle__chosen" id="k-line">
                    <h2 class="k-title">{{ translate('what_did_this_line_pay') }}</h2>
                    <p class="k-settle__big"><b class="k-num" dir="ltr">{{ amountWithCode($chosenLeft->toStorage(), $chosen->currency) }}</b><span>{{ translate('not_used_yet') }}</span></p>
                    @if ($chosen->may_repeat)
                        <form method="POST" action="{{ route('admin.accounting.odoo.settlements.bank.repeat', $chosen->id) }}">
                            @csrf
                            <p>{{ translate('the_same_day_and_amount_came_by_another_way_too') }}</p>
                            <button class="k-btn k-btn--secondary k-btn--sm" type="submit" name="is_the_same" value="1">{{ translate('the_same_again') }}</button>
                            <button class="k-btn k-btn--secondary k-btn--sm" type="submit" name="is_the_same" value="0">{{ translate('one_more') }}</button>
                        </form>
                    @elseif ($chosenLeft->isPositive())
                        @if ($mayHavePaid->isEmpty() && $mayBe->isEmpty())
                            <p class="k-muted">{{ translate('no_open_payout_goes_by_its_words_or_its_amount') }}</p>
                        @else
                            <form class="k-settle__new" method="POST" action="{{ route('admin.accounting.odoo.settlements.bank.payout', $chosen->id) }}">
                                @csrf
                                @foreach ($mayHavePaid as $may)
                                    @php $announced = $may['payout']; @endphp
                                    <label class="k-settle__may">
                                        <input type="radio" name="payout" value="{{ $announced->id }}" required @checked($loop->count === 1 && $may['is_named'])>
                                        <span><b><bdi>{{ $announced->reference }}</bdi></b> <span class="k-num" dir="ltr">{{ amountWithCode($may['open']->toStorage(), $announced->currency) }}</span><small><bdi>{{ $announced->source->name }}</bdi></small><small>{{ $may['is_named'] ? translate('the_line_names_it') : translate('only_the_amount_is_the_same_look_at_it_first') }}</small></span>
                                    </label>
                                @endforeach
                                @foreach ($mayBe as $may)
                                    <label class="k-settle__may">
                                        <input type="radio" name="payout" value="transfer-{{ $may['transfer']->id }}" required @checked($mayHavePaid->isEmpty() && $loop->count === 1 && $may['is_named'])>
                                        <span><b><bdi>{{ $may['transfer']->nameOfIt() }}</bdi></b> <span class="k-num" dir="ltr">{{ amountWithCode($may['open']->toStorage(), $may['transfer']->currency ?? $chosen->currency) }}</span><small>{{ translate('cash_a_shipping_company_paid_over') }} <bdi>{{ $may['transfer']->provider }}</bdi></small><small>{{ $may['is_named'] ? translate('the_line_names_it') : translate('only_the_amount_is_the_same_look_at_it_first') }}</small></span>
                                    </label>
                                @endforeach
                                <x-k.field :label="translate('amount')" for="k-use-amount" :error="$errors->first('amount')"><input class="form-control" type="number" step="0.001" min="0.001" id="k-use-amount" name="amount" value="{{ old('amount', amountForAFile($chosenLeft->toStorage(), $chosen->currency)) }}" dir="ltr"></x-k.field>
                                <x-k.field :label="translate('the_bank_kept')" for="k-use-fee" :error="$errors->first('bank_fee')" :hint="translate('only_what_the_bank_itself_says')"><input class="form-control" type="number" step="0.001" min="0" id="k-use-fee" name="bank_fee" value="{{ old('bank_fee', $chosen->charge === null ? '' : amountForAFile($chosen->charge, $chosen->currency)) }}" dir="ltr"></x-k.field>
                                @if ($mayHavePaid->contains(fn (array $may): bool => $may['payout']->currency !== $chosen->currency))
                                    <x-k.field :label="translate('settled_of_the_payout')" for="k-use-settled" :error="$errors->first('settled')" :hint="translate('empty_means_all_that_is_open')"><input class="form-control" type="number" step="0.001" min="0.001" id="k-use-settled" name="settled" value="{{ old('settled') }}" dir="ltr"></x-k.field>
                                    <x-k.field :label="translate('rate_of_that_day')" for="k-use-rate" :error="$errors->first('rate')" :hint="translate('empty_takes_the_rate_of_the_shop_of_today_and_keeps_it')"><input class="form-control" type="number" step="any" min="0" id="k-use-rate" name="rate" value="{{ old('rate') }}" dir="ltr"></x-k.field>
                                    <x-k.field :label="translate('day_of_the_rate')" for="k-use-day" :error="$errors->first('exchanged_on')"><input class="form-control" type="date" id="k-use-day" name="exchanged_on" value="{{ old('exchanged_on') }}"></x-k.field>
                                @endif
                                <button class="k-btn k-btn--primary" type="submit">{{ translate('it_paid_this') }}</button>
                            </form>
                        @endif
                    @elseif ($chosenLeft->isNegative())
                        <form class="k-settle__new" method="POST" action="{{ route('admin.accounting.odoo.settlements.bank.fee', $chosen->id) }}">
                            @csrf
                            <x-k.field :label="translate('fee_of_which_statement')" for="k-fee-statement" :error="$errors->first('statement')"><select class="form-select" id="k-fee-statement" name="statement" required><option value=""></option>@foreach ($statements as $statement)<option value="{{ $statement->id }}">{{ $statement->source->name }} {{ $statement->number }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('fee')" for="k-fee-kind" :error="$errors->first('kind')"><select class="form-select" id="k-fee-kind" name="kind" required><option value=""></option>@foreach (MovementKind::fees() as $kind)<option value="{{ $kind->value }}">{{ $kind->inWords() }}</option>@endforeach</select></x-k.field>
                            <button class="k-btn k-btn--primary" type="submit">{{ translate('it_was_this_fee') }}</button>
                        </form>
                        <form class="k-settle__new" method="POST" action="{{ route('admin.accounting.odoo.settlements.bank.reverse', $chosen->id) }}">
                            @csrf
                            <x-k.field :label="translate('or_it_took_back_the_line')" for="k-reverse"><select class="form-select" id="k-reverse" name="by" required><option value=""></option>@foreach ($lines->getCollection()->filter(fn ($line): bool => $line->reversed_by_id === null && $line->amount === ltrim($chosen->amount, '-')) as $line)<option value="{{ $line->id }}">{{ dateForItsReaders($line->booked_on, 'j M Y') }} {{ $line->reference }}</option>@endforeach</select></x-k.field>
                            <button class="k-btn k-btn--secondary" type="submit">{{ translate('the_two_undo_each_other') }}</button>
                        </form>
                    @endif
                </aside>
            @else
                <aside>
                    <h2 class="k-title">{{ translate('files_that_were_taken') }}</h2>
                    @forelse ($files as $file)
                        <div class="k-settle__payout"><b><bdi>{{ $file->name }}</bdi></b><span class="k-num">{{ number_format($file->lines_taken) }}</span><small>{{ dateForItsReaders($file->period_from, 'j M') }} – {{ dateForItsReaders($file->period_until, 'j M Y') }}</small><small>{{ translate('lines_that_were_here_already') }}: <span class="k-num">{{ number_format($file->lines_known) }}</span></small></div>
                    @empty
                        <p class="k-muted">{{ translate('none') }}</p>
                    @endforelse
                </aside>
            @endif
        </div>
    </div>
@endsection
