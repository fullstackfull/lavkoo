@php use App\Models\Profile\ProfileLedgerEntry; use App\Services\Profiles\Commission\CommissionWords; @endphp
@extends('layouts.admin.app')

@section('title', translate('statements'))

@section('content')
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('statements')" :subtitle="translate('what_each_person_is_to_be_paid_and_somebody_pays_it_outside_the_shop')" />
        @include('admin-views.creator-commissions._head', ['at' => 'statements'])
        @if ($isTrial)@include('admin-views.creator-commissions._trial')@endif

        <x-k.pane class="k-people__room" :title="$isTrial ? translate('what_could_be_approved_if_it_were_real') : translate('what_can_be_paid_now')">
            @if ($each->isEmpty())
                <x-k.empty icon="coins" :title="translate('nothing_is_earned_yet')" />
            @else
                <ul class="k-due">
                    @foreach ($each as $row)
                        @php $__open = $open[$row['profile_id'] . ':' . $row['company'] . ':' . $row['currency']] ?? null; $__has = $isTrial ? $row['ready'] : $row['approved']; @endphp
                        <li>
                            <span><b><bdi>{{ $people[$row['profile_id']] ?? $row['profile_id'] }}</bdi></b>
                                <small>@if ($__has < 0){{ translate('taken_off_the_next_payment') }} <bdi class="k-num">{{ amountWithCode(amount: -$__has, currencyCode: $row['currency']) }}</bdi>@elseif ($__has > $row['payable']){{ translate('carried_to_the_next_one') }}: <bdi class="k-num">{{ amountWithCode(amount: $__has - $row['payable'], currencyCode: $row['currency']) }}</bdi>@endif</small></span>
                            <b class="k-num k-due__sum">{{ amountWithCode(amount: $row['payable'], currencyCode: $row['currency']) }}</b>
                            @if ($__open)<a class="k-btn k-btn--secondary" href="{{ route('admin.creator-commissions.statements.show', $__open) }}">{{ translate('open_the_statement') }}</a>
                            @elseif (!$isTrial && $row['payable'] > 0)
                                <form method="post" action="{{ route('admin.creator-commissions.statements.draw') }}">@csrf<input type="hidden" name="profile_id" value="{{ $row['profile_id'] }}"><input type="hidden" name="currency" value="{{ $row['currency'] }}"><input type="hidden" name="company" value="{{ $row['company'] }}"><button class="k-btn k-btn--primary">{{ translate('draw_a_statement') }}</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-k.pane>

        @unless ($isTrial)
            @if ($asked->isNotEmpty())
                <x-k.pane class="k-people__room" :title="translate('amounts_that_wait_for_a_second_person')">
                    <ul class="k-asked">@foreach ($asked as $one)<li><div><b><bdi>{{ $everybody[$one->payload['profile_id']] ?? '' }}</bdi></b><small>{{ CommissionWords::entry($one->payload['type']) }} <bdi class="k-num">{{ amountWithCode(amount: $one->amount, currencyCode: $one->currency) }}</bdi> <span dir="auto">{{ $one->request_note }}</span></small></div>@include('admin-views.creator-commissions._answer', ['asked' => $one])</li>@endforeach</ul>
                </x-k.pane>
            @endif
            <details class="k-people__new" @if ($errors->any()) open @endif>
                <summary><x-k.icon name="plus" :size="17" /> {{ translate('an_amount_no_order_brought') }}</summary>
                <form method="post" action="{{ route('admin.creator-commissions.statements.enter') }}" class="k-pane k-sheet">
                    @csrf
                    <x-k.part :title="translate('an_amount_no_order_brought')" :lead="translate('it_counts_when_a_second_person_agrees')">
                        <x-k.line :label="translate('person')" for="profile_id" kind="middle"><select class="form-select" id="profile_id" name="profile_id" required>@foreach ($everybody as $id => $name)<option value="{{ $id }}" @selected((int) old('profile_id') === $id)>{{ $name }}</option>@endforeach</select></x-k.line>
                        <x-k.line :label="translate('what_it_is')" for="type" kind="middle"><select class="form-select" id="type" name="type">@foreach (ProfileLedgerEntry::BY_HAND as $type)<option value="{{ $type }}" @selected(old('type') === $type)>{{ CommissionWords::entry($type) }}</option>@endforeach</select></x-k.line>
                        <x-k.line :label="translate('amount')" for="amount" kind="middle" :hint="translate('a_correction_below_zero_takes_away')"><input class="form-control" type="number" step="any" id="amount" name="amount" value="{{ old('amount') }}" required></x-k.line>
                        <x-k.line :label="translate('currency')" for="currency" kind="middle"><select class="form-select" id="currency" name="currency">@foreach ($currencies as $code)<option value="{{ $code }}" @selected(old('currency') === $code)>{{ $code }}</option>@endforeach</select></x-k.line>
                        <x-k.line :label="translate('why')" for="note" kind="middle"><input class="form-control" id="note" name="note" maxlength="200" value="{{ old('note') }}" required></x-k.line>
                    </x-k.part>
                    <div class="k-people__do"><button class="k-btn k-btn--primary"><x-k.icon name="send" :size="16" /> {{ translate('ask_a_second_person') }}</button></div>
                </form>
            </details>
        @endunless

        @if ($statements->isNotEmpty())
            <x-k.pane class="k-people__room" :title="translate('all_statements')" :note="(string) $statements->total()">
                <ul class="k-due">
                    @foreach ($statements as $statement)
                        <li><span><b><a href="{{ route('admin.creator-commissions.statements.show', $statement) }}"><bdi>{{ $people[$statement->profile_id] ?? $statement->profile_id }}</bdi></a></b><small><bdi dir="ltr">{{ $statement->reference }}</bdi> <span>{{ dateForItsReaders($statement->created_at, 'j F Y') }}</span></small></span>
                            <b class="k-num k-due__sum">{{ amountWithCode(amount: $statement->to_pay, currencyCode: $statement->currency) }}</b>
                            <span @class(['k-people__state', 'is-shown' => $statement->status === 'paid'])>{{ CommissionWords::statement($statement) }}</span></li>
                    @endforeach
                </ul>
                {!! $statements->links() !!}
            </x-k.pane>
        @endif
    </div>
@endsection
