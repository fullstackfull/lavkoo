@php
    use App\Services\Odoo\Channels\FeesOfAStatement;
    use App\Services\Odoo\Channels\InWords;
    use App\Services\Odoo\Channels\MovementGroup;
    use App\Services\Odoo\Channels\MovementKind;
    use App\Services\OperationalCosts\Support\Money;

    $money = static fn (mixed $amount): string => amountWithCode((string) $amount, $statement->currency);
    $steps = array_filter(array_map(static fn (MovementGroup $group): array => ['label' => $group->inWords(), 'sum' => $figures->of($group)], array_filter(MovementGroup::cases(), static fn (MovementGroup $group): bool => $group !== MovementGroup::Transfer)), static fn (array $step): bool => !$step['sum']->isZero());
    if (!$figures->opening->isZero()) {
        array_unshift($steps, ['label' => translate('balance_at_the_start'), 'sum' => $figures->opening]);
    }
    if (!$figures->aside->isZero()) {
        $steps[] = ['label' => translate('set_aside_until_it_has_a_name'), 'sum' => $figures->aside];
    }
    $widest = max(1, ...array_map(static fn (array $step): float => $step['sum']->abs()->toFloat(), $steps ?: [['sum' => $figures->payable()]]));
    $partOf = static fn (?Money $sum): float => $sum === null ? 0.0 : min(100, round($sum->abs()->toFloat() / $widest * 100, 2));
    $inFull = static fn (?Money $sum): string => $sum === null ? '—' : $money($sum->toStorage());
    $sides = [FeesOfAStatement::STATEMENT, FeesOfAStatement::INTERFACE, FeesOfAStatement::INVOICE, FeesOfAStatement::BANK];
    $here = static fn (?string $show = null): string => route('admin.accounting.odoo.settlements.statement', ['statement' => $statement->id] + ($show === null ? [] : ['show' => $show]));
    $isApproved = $statement->approved_at !== null;
@endphp
@extends('layouts.admin.app')

@section('title', $statement->number)

@section('content')
    <x-k.area name="settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="$statement->number" :subtitle="dateForItsReaders($statement->period_from, 'j M') . ' – ' . dateForItsReaders($statement->period_until, 'j M Y')" :back="route('admin.accounting.odoo.settlements.source', $statement->source_id)" :back-label="$statement->source->name">
            @if (!$isApproved)
                <x-slot:actions>
                    <form method="POST" action="{{ route('admin.accounting.odoo.settlements.take-back', $statement->id) }}">@csrf<button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="undo" :size="16" />{{ translate('take_back_what_was_written') }}</button></form>
                    @if ($figures->canBeApproved())
                        <form method="POST" action="{{ route('admin.accounting.odoo.settlements.approve', $statement->id) }}">@csrf<button class="k-btn k-btn--primary" type="submit"><x-k.icon name="check" :size="16" />{{ translate('approve_this_statement') }}</button></form>
                    @endif
                </x-slot:actions>
            @endif
        </x-k.page-header>

        <div class="k-settle__stage">
            <div class="k-settle__big"><b class="k-num" dir="ltr">{{ $figures->open() === null ? '—' : $money($figures->open()->toStorage()) }}</b><span>{{ $figures->open() === null ? translate('the_payout_is_shared_and_came_in_part_so_nobody_knows_the_share') : translate('still_open') }}</span></div>
            <p class="k-settle__line"><x-k.badge :tone="InWords::toneOf($state)">{{ InWords::state($state) }}</x-k.badge> {{ translate('money_state_' . $state->value . '_means') }}@if ($isApproved) <span class="k-muted">{{ translate('approved_on') }} {{ dateForItsReaders($statement->approved_at, 'j M Y') }}</span>@endif</p>
        </div>

        <section class="k-settle__falls" aria-label="{{ translate('from_the_sale_to_the_bank') }}">
            @foreach ($steps as $step)
                <div @class(['is-less' => $step['sum']->isNegative()])>
                    <span>{{ $step['label'] }}</span>
                    <i style="--k-part:{{ $partOf($step['sum']) }}" aria-hidden="true"></i>
                    <b class="k-num" dir="ltr">{{ $money($step['sum']->toStorage()) }}</b>
                </div>
            @endforeach
            @foreach ([['owed_by_the_statement', $figures->payable()], ['announced_to_be_paid', $figures->announced], ['came_into_the_bank', $figures->arrived], ['stays_with_the_channel', $figures->closing()], ['held_back', $figures->held()]] as $index => [$label, $sum])
                <div @class(['is-sum' => $index === 0, 'is-after' => $index > 0 && $label !== 'came_into_the_bank'])>
                    <span>{{ translate($label) }}</span>
                    <i style="--k-part:{{ $partOf($sum) }}" aria-hidden="true"></i>
                    <b class="k-num" dir="ltr">{{ $inFull($sum) }}</b>
                </div>
            @endforeach
            @if (!$figures->agreesWithThePaper())
                <p class="k-settle__refusal"><x-k.icon name="alert" :size="18" />{{ translate('the_paper_says_another_total') }}: <span class="k-num" dir="ltr">{{ $money($statement->payable_stated) }}</span></p>
            @endif
        </section>

        @if ($aside->isNotEmpty())
            <section class="k-settle__ask">
                <h2 class="k-title">{{ translate('what_are_these') }}</h2>
                <p class="k-muted">{{ translate('they_stand_under_no_heading_until_you_name_them_your_answer_is_kept_for_this_source') }}</p>
                @foreach ($aside as $index => $label)
                    <form method="POST" action="{{ route('admin.accounting.odoo.settlements.kind', $statement->id) }}">
                        @csrf
                        <input type="hidden" name="label" value="{{ $label->label }}">
                        <label for="k-kind-{{ $index }}"><b><bdi>{{ $label->label }}</bdi></b> <span class="k-num">× {{ number_format($label->lines_of_it) }}</span> <span class="k-num" dir="ltr">{{ $money($label->came_to) }}</span></label>
                        <select class="form-select" id="k-kind-{{ $index }}" name="kind" required>
                            <option value="">{{ translate('choose') }}</option>
                            @foreach (MovementKind::cases() as $kind)<option value="{{ $kind->value }}">{{ $kind->inWords() }}</option>@endforeach
                        </select>
                        <button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('give_it_this_name') }}</button>
                    </form>
                @endforeach
            </section>
        @endif

        @if ($doubtful->isNotEmpty())
            <section class="k-settle__ask">
                <h2 class="k-title">{{ translate('are_these_the_same_as_in_another_statement') }}</h2>
                @foreach ($doubtful as $line)
                    <form method="POST" action="{{ route('admin.accounting.odoo.settlements.repeat', $line->id) }}">
                        @csrf
                        <span><b><bdi>{{ $line->label }}</bdi></b> <bdi class="k-num">{{ $line->order_reference }}</bdi> <span class="k-num" dir="ltr">{{ $money($line->amount) }}</span> {{ dateForItsReaders($line->happened_on, 'j M Y') }}</span>
                        <button class="k-btn k-btn--secondary k-btn--sm" type="submit" name="is_the_same" value="1">{{ translate('the_same_again') }}</button>
                        <button class="k-btn k-btn--secondary k-btn--sm" type="submit" name="is_the_same" value="0">{{ translate('one_more') }}</button>
                    </form>
                @endforeach
            </section>
        @endif

        @if ($fees !== [])
            <section>
                <h2 class="k-title">{{ translate('each_fee_and_who_tells_of_it') }}</h2>
                <p class="k-muted">{{ translate('several_may_tell_of_one_fee_it_counts_once') }}</p>
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('fee') }}</th>@foreach ($sides as $side)<th class="k-table__num">{{ translate('money_side_' . $side) }}</th>@endforeach<th class="k-table__num">{{ translate('counted_once') }}</th></tr></thead>
                        <tbody>
                            @foreach ($fees as $fee)
                                <tr>
                                    <td class="k-cell--grows">{{ $fee->kind->inWords() }}@if ($fee->kind->isOfThePeriod()) <small class="k-muted">{{ translate('for_the_period') }}</small>@endif</td>
                                    @foreach ($sides as $side)<td class="k-table__num" data-label="{{ translate('money_side_' . $side) }}"><span class="k-num" dir="ltr">{{ isset($fee->told[$side]) ? $money($fee->told[$side]->toStorage()) : '—' }}</span></td>@endforeach
                                    <td class="k-table__num" data-label="{{ translate('counted_once') }}"><b class="k-num" dir="ltr">{{ $money($fee->counted()->toStorage()) }}</b>@if ($fee->sidesAgree() === false) <x-k.badge tone="danger">{{ translate('they_differ') }}</x-k.badge>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <div class="k-settle__sides">
            <section>
                <h2 class="k-title">{{ translate('payouts_of_this_statement') }}</h2>
                @forelse ($parts as $part)
                    @php $stands = $payoutStates[$part->payout_id]; @endphp
                    <div class="k-settle__payout">
                        <b><bdi>{{ $part->payout->reference }}</bdi></b>
                        <span class="k-num" dir="ltr">{{ $money($part->amount) }}</span>
                        <small>{{ $part->payout->state === 'announced' ? InWords::state($stands['state']) : translate('money_payout_' . $part->payout->state) }}</small>
                        <small>{{ dateForItsReaders($part->payout->announced_on, 'j M Y') }}</small>
                        @if ($part->payout->state === 'announced' && $stands['arrived']->isZero())
                            <form method="POST" action="{{ route('admin.accounting.odoo.settlements.end-payout', $part->payout_id) }}">
                                @csrf
                                <button class="k-btn k-btn--ghost k-btn--sm" type="submit" name="state" value="failed">{{ translate('it_failed') }}</button>
                                <button class="k-btn k-btn--ghost k-btn--sm" type="submit" name="state" value="cancelled">{{ translate('it_was_called_off') }}</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="k-muted">{{ translate('none_was_written_down_yet') }}</p>
                @endforelse
                @if ($figures->closing()->isPositive())
                    <details class="k-settle__names" @if ($errors->any()) open @endif>
                        <summary>{{ translate('write_a_payout_down') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                        <form class="k-settle__new" method="POST" action="{{ route('admin.accounting.odoo.settlements.announce', $statement->id) }}">
                            @csrf
                            <div class="k-fields">
                                <x-k.field :label="translate('reference_of_the_payout')" for="k-pay-reference" :error="$errors->first('reference')" required><input class="form-control" type="text" id="k-pay-reference" name="reference" maxlength="191" value="{{ old('reference') }}" dir="ltr" required></x-k.field>
                                <x-k.field :label="translate('amount')" for="k-pay-amount" :error="$errors->first('amount')" required><input class="form-control" type="number" step="0.001" min="0.001" id="k-pay-amount" name="amount" value="{{ old('amount', amountForAFile($figures->closing()->toStorage(), $statement->currency)) }}" dir="ltr" required></x-k.field>
                                <x-k.field :label="translate('of_it_for_this_statement')" for="k-pay-part" :error="$errors->first('part')" :hint="translate('empty_means_all_of_it')"><input class="form-control" type="number" step="0.001" min="0.001" id="k-pay-part" name="part" value="{{ old('part') }}" dir="ltr"></x-k.field>
                                <x-k.field :label="translate('the_day_it_was_announced')" for="k-pay-day" :error="$errors->first('on')"><input class="form-control" type="date" id="k-pay-day" name="on" value="{{ old('on') }}"></x-k.field>
                            </div>
                            <button class="k-btn k-btn--primary" type="submit">{{ translate('write_it_down') }}</button>
                            <button class="k-btn k-btn--ghost" type="submit" formaction="{{ route('admin.accounting.odoo.settlements.share', $statement->id) }}">{{ translate('it_is_there_already_give_this_much_of_it_here') }}</button>
                        </form>
                    </details>
                @endif
            </section>
            <aside>
                <h2 class="k-title">{{ translate('documents_in_odoo') }}</h2>
                @if ($documents === null)
                    <p class="k-muted">{{ translate('the_work_with_odoo_is_not_open_for_settlements') }}</p>
                @else
                    @forelse ($documents as $document)
                        <p><bdi class="k-num" dir="ltr">{{ $document->model }} {{ $document->id }}</bdi></p>
                    @empty
                        <p class="k-muted">{{ translate('no_document_is_tied_to_it') }}</p>
                    @endforelse
                @endif
            </aside>
        </div>

        <section>
            <h2 class="k-title">{{ translate('lines_of_the_statement') }}</h2>
            <x-k.tabs :items="array_merge([['label' => translate('all'), 'href' => $here(), 'active' => $only === null]], $figures->linesAside > 0 ? [['label' => translate('set_aside'), 'href' => $here('aside'), 'count' => number_format($figures->linesAside), 'active' => $only === 'aside']] : [], array_map(static fn (string $kind): array => ['label' => MovementKind::from($kind)->inWords(), 'href' => $here($kind), 'active' => $only === MovementKind::from($kind)], array_keys($figures->byKind)))" />
            <div class="k-table-wrap">
                <table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('on_the_statement') }}</th><th>{{ translate('kind') }}</th><th>{{ translate('order') }}</th><th>{{ translate('who_fulfils') }}</th><th>{{ translate('day') }}</th><th class="k-table__num">{{ translate('amount') }}</th></tr></thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td class="k-cell--grows"><bdi>{{ $line->label }}</bdi></td>
                                <td data-label="{{ translate('kind') }}">{{ $line->kind?->inWords() ?? translate('set_aside') }}@if ($line->tax_of) <small class="k-muted">{{ $line->tax_of->inWords() }}</small>@endif @if ($line->kind === MovementKind::Discount) <small class="k-muted">{{ $line->funded_by === null ? translate('nobody_said_who_pays_it') : translate('paid_by_the_' . $line->funded_by) }}</small>@endif</td>
                                <td data-label="{{ translate('order') }}"><bdi class="k-num" dir="ltr">{{ $line->order_reference ?? '—' }}</bdi></td>
                                <td data-label="{{ translate('who_fulfils') }}">{{ $line->fulfilled_by === null ? '—' : translate('fulfilled_by_the_' . $line->fulfilled_by) }}</td>
                                <td data-label="{{ translate('day') }}">{{ dateForItsReaders($line->happened_on, 'j M Y') }}</td>
                                <td class="k-table__num" data-label="{{ translate('amount') }}"><b class="k-num" dir="ltr">{{ $money($line->amount) }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $lines->links() }}
        </section>
    </div>
@endsection
