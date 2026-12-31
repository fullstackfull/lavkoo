@php
    use App\Models\Profile\ProfileStatement;
    use App\Services\Profiles\Commission\CommissionWords;
    $__money = static fn (float $amount): string => amountWithCode(amount: $amount, currencyCode: $statement->currency);
    $__isOpen = in_array($statement->status, [ProfileStatement::DRAFT, ProfileStatement::APPROVED], true);
    $__at = match (true) { $statement->status === ProfileStatement::PAID => 4, $statement->waitsForTheSecondWord() => 3, $statement->status === ProfileStatement::APPROVED => 2, default => 1 };
@endphp
@extends('layouts.admin.app')

@section('title', $statement->reference)

@section('content')
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="$person" :subtitle="translate('statement_of_a_person') . ' ' . $statement->reference" :back="route('admin.creator-commissions.statements.index')" :backLabel="translate('statements')">
            <x-slot:actions><form method="post" action="{{ route('admin.creator-commissions.statements.export', $statement) }}" class="m-0">@csrf<button class="k-btn k-btn--secondary"><x-k.icon name="download" :size="16" /> {{ translate('this_statement_as_a_file') }}</button></form></x-slot:actions>
        </x-k.page-header>
        @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><p>{{ $errors->first() }}</p></div>@endif

        <section class="k-pane k-night k-stage k-topay" aria-label="{{ translate('to_pay') }}">
            <div class="k-topay__sum">
                <span>{{ $statement->status === ProfileStatement::PAID ? translate('line_is_paid') : translate('to_pay') }}</span>
                <b class="k-num">{{ $__money($statement->to_pay) }}</b>
                <small>{{ $statement->status === ProfileStatement::CANCELLED ? translate('cancelled_statement') : CommissionWords::statement($statement) }}</small>
            </div>
            <dl class="k-brought__beside">
                <div><dt>{{ translate('carried_from_the_statement_before') }}</dt><dd class="k-num">{{ $__money($statement->opening) }}</dd></div>
                <div><dt>{{ translate('earned_by_orders') }}</dt><dd class="k-num">{{ $__money($statement->earned) }}</dd></div>
                @if ($statement->reversed != 0)<div><dt>{{ translate('taken_back') }}</dt><dd class="k-num">{{ $__money($statement->reversed) }}</dd></div>@endif
                @if ($statement->fees != 0)<div><dt>{{ translate('other_amounts') }}</dt><dd class="k-num">{{ $__money($statement->fees) }}</dd></div>@endif
                @if ($statement->carried != 0)<div><dt>{{ translate('carried_to_the_next_one') }}</dt><dd class="k-num">{{ $__money($statement->carried) }}</dd></div>@endif
            </dl>
            @if ($statement->status !== ProfileStatement::CANCELLED)<x-k.steps class="k-topay__way" :items="[translate('drawn'), translate('a_second_person_approves'), translate('somebody_pays_outside_the_shop'), translate('a_second_person_confirms')]" :at="$__at" />@endif
        </section>

        @if ($saysTooMuch)<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><p>{{ translate('goods_came_back_since_so_it_says_more_than_is_owed_cancel_it_and_draw_another') }}</p></div>@endif

        @if ($__isOpen)
            <x-k.pane class="k-people__room" :title="translate('what_is_next')">
                @if ($statement->waitsForTheSecondWord())<p>{{ translate('somebody_wrote_that_it_was_paid') }}: <bdi>{{ dateForItsReaders($statement->paid_on, 'j F Y') }}</bdi>, <bdi>{{ $statement->paid_note }}</bdi></p>@endif
                @if ($asked)
                    <div class="k-asked__one"><p>{{ $statement->waitsForTheSecondWord() ? translate('look_whether_it_was_really_paid_and_agree') : translate('look_at_what_stands_below_and_agree') }}</p>@include('admin-views.creator-commissions._answer')</div>
                @elseif ($statement->status === ProfileStatement::APPROVED)
                    <p>{{ translate('pay_it_outside_the_shop_and_then_write_here_when_and_how') }}</p>
                    <form method="post" action="{{ route('admin.creator-commissions.statements.paid', $statement) }}" class="k-topay__write">
                        @csrf
                        <label>{{ translate('day_of_the_payment') }}<input class="form-control" type="date" name="paid_on" max="{{ now()->toDateString() }}" value="{{ old('paid_on', now()->toDateString()) }}" required></label>
                        <label>{{ translate('how_it_was_paid') }}<input class="form-control" name="paid_note" maxlength="200" value="{{ old('paid_note') }}" placeholder="{{ translate('for_example_the_number_of_the_transfer') }}" required></label>
                        <button class="k-btn k-btn--primary">{{ translate('it_was_paid') }}</button>
                    </form>
                @endif
                <form method="post" action="{{ route('admin.creator-commissions.statements.cancel', $statement) }}" class="k-topay__cancel">@csrf<button class="k-btn k-btn--ghost" data-k-sure="{{ translate('cancel_this_statement_question') }}">{{ translate('cancel_this_statement') }}</button></form>
            </x-k.pane>
        @elseif ($statement->status === ProfileStatement::PAID)
            <div class="k-word k-word--good"><x-k.icon name="check" :size="17" /><p>{{ translate('paid_outside_the_shop') }}: <bdi>{{ dateForItsReaders($statement->paid_on, 'j F Y') }}</bdi>, <bdi>{{ $statement->paid_note }}</bdi></p></div>
        @endif

        <x-k.pane class="k-people__room" :title="translate('what_stands_on_it')" :note="(string) $entries->total()">
            <div class="table-responsive">
                <table class="k-table k-people__orders k-people__entries">
                    <thead><tr><th>{{ translate('type') }}</th><th>{{ translate('date') }}</th><th>{{ translate('order') }}</th><th>{{ translate('note') }}</th><th class="text-end">{{ translate('amount') }}</th></tr></thead>
                    <tbody>@foreach ($entries as $entry)<tr>
                        <td>{{ CommissionWords::entry($entry->type) }}</td><td>{{ dateForItsReaders($entry->created_at, 'j F Y') }}</td>
                        <td>@isset($orders[$entry->id])<a href="{{ route('admin.orders.details', $orders[$entry->id]) }}"><bdi>{{ $orders[$entry->id] }}</bdi></a>@endisset</td><td dir="auto">{{ $entry->note }}</td><td class="text-end"><span class="k-num">{{ $__money($entry->change()) }}</span></td>
                    </tr>@endforeach</tbody>
                </table>
            </div>
            {!! $entries->links() !!}
        </x-k.pane>
    </div>
@endsection
