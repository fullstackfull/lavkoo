@php
    use App\Services\CourierCash\StateOfALine;
    use App\Services\OperationalCosts\Support\Money;

    $due = $collected->minus($fees);
    $difference = $sheet->paid_out === null ? null : Money::of($sheet->paid_out)->minus($due);
    $back = route('admin.orders.courier-cash.courier', ['courier' => $sheet->courier]);
    $here = static fn (?StateOfALine $state): string => route('admin.orders.courier-cash.sheet', ['statement' => $sheet->id] + ($state === null ? [] : ['show' => $state->value]));
@endphp
@extends('layouts.admin.app')

@section('title', $sheet->number)

@section('content')
    <x-k.area name="orders" script />
    <div class="content container-fluid k-courier-cash">
        <x-k.page-header :title="$sheet->number" :subtitle="$name" :back="$back" :back-label="$name">
            @if ($sheet->taken_back_at === null)
                <x-slot:actions>
                    <form method="POST" action="{{ route('admin.orders.courier-cash.take-back', $sheet->id) }}">
                        @csrf
                        <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="undo" :size="16" />{{ translate('take_this_sheet_back') }}</button>
                    </form>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        @if ($sheet->taken_back_at)
            <p class="k-courier-cash__off"><x-k.icon name="alert" :size="18" />{{ translate('this_sheet_was_taken_back_and_counts_no_more') }}</p>
        @endif

        <dl class="k-courier-cash__sum">
            <div><dt>{{ translate('cash_on_the_sheet') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($collected->toFloat(), $sheet->currency) }}</dd></div>
            <div><dt>{{ translate('fees') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($fees->toFloat(), $sheet->currency) }}</dd></div>
            <div><dt>{{ translate('it_should_have_paid') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($due->toFloat(), $sheet->currency) }}</dd></div>
            @if ($difference !== null)
                <div><dt>{{ translate('what_reached_the_bank') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($sheet->paid_out, $sheet->currency) }}</dd></div>
                <div @class(['is-off' => !$difference->isZero()])><dt>{{ translate('difference') }}</dt><dd class="k-num" dir="ltr">{{ amountWithCode($difference->toFloat(), $sheet->currency) }}</dd></div>
            @endif
        </dl>

        <x-k.tabs :items="array_merge(
            [['label' => translate('all'), 'href' => $here(null), 'count' => number_format($counts->sum()), 'active' => $only === null]],
            array_map(static fn (StateOfALine $state): array => ['label' => $state->inWords(), 'href' => $here($state), 'count' => number_format($counts[$state->value]), 'active' => $only === $state], array_values(array_filter(StateOfALine::cases(), static fn (StateOfALine $state): bool => isset($counts[$state->value])))),
        )" />

        <div class="k-table-wrap">
            <table class="k-table k-table--folds">
                <thead>
                    <tr>
                        <th>{{ translate('on_the_sheet') }}</th>
                        <th>{{ translate('order') }}</th>
                        <th class="k-table__num">{{ translate('the_courier_says') }}</th>
                        <th class="k-table__num">{{ translate('taken_at_the_door') }}</th>
                        <th class="k-table__num">{{ translate('fees') }}</th>
                        <th>{{ translate('status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $line)
                        @php
                            ['state' => $state, 'cash' => $of] = $states[$line->id];
                        @endphp
                        <tr>
                            <td class="k-cell--grows"><bdi class="k-num" dir="ltr">{{ $line->reference }}</bdi> <span class="k-note">{{ translate('line') }} <span class="k-num">{{ $line->line }}</span></span></td>
                            <td>@if ($of)<a class="k-num" href="{{ route('admin.orders.details', ['id' => $line->order_id]) }}">{{ $line->order_id }}</a>@else — @endif</td>
                            <td class="k-table__num"><b class="k-num" dir="ltr">{{ amountWithCode($line->collected, $line->currency) }}</b></td>
                            <td class="k-table__num"><span class="k-num" dir="ltr">{{ $of?->hasArrived ? amountWithCode($of->taken->toFloat(), $of->currency) : '—' }}</span></td>
                            <td class="k-table__num"><span class="k-num" dir="ltr">{{ amountWithCode($line->fee, $line->currency) }}</span></td>
                            <td>
                                <x-k.badge :tone="$state->tone()">{{ $state->inWords() }}</x-k.badge>
                                @if (in_array($state, [StateOfALine::Short, StateOfALine::TooMuch], true))<span class="k-num k-note" dir="ltr">{{ amountWithCode($of->left()->abs()->toFloat(), $of->currency) }}</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $lines->links() }}
    </div>
@endsection
