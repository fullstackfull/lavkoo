@extends('layouts.admin.app')

@section('title', translate('what_does_not_agree'))

@section('content')
    <x-k.area name="payment-settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="translate('what_does_not_agree')" :subtitle="translate('one_person_says_why_and_another_agrees_and_no_entry_is_made_to_balance_it')" />
        @include('admin-views.payment-settlements.partials._ways', ['at' => 'differences'])
        @include('admin-views.payment-settlements.partials._filters', ['action' => route('admin.payment-settlements.differences.index'), 'show' => $isOver ? 'over' : null, 'searchHint' => translate('the_number_of_a_payment_a_statement_or_a_transfer')])
        <nav class="k-settle__either" aria-label="{{ translate('state_of_the_money') }}">
            <a class="k-chip" href="{{ route('admin.payment-settlements.differences.index') }}" @if (!$isOver) aria-current="true" @endif>{{ translate('waits_for_somebody_to_look') }}</a>
            <a class="k-chip" href="{{ route('admin.payment-settlements.differences.index', ['show' => 'over']) }}" @if ($isOver) aria-current="true" @endif>{{ translate('agreed_or_over') }}</a>
        </nav>
        @if ($errors->any())<p class="k-field__error" role="alert">{{ $errors->first() }}</p>@endif
        @if ($differences->isEmpty())
            <x-k.empty scene="rings" :title="$isOver ? translate('nothing_is_here') : translate('everything_agrees')" />
        @else
            <ul class="k-settle__differences">
                @foreach ($differences as $row)
                    @include('admin-views.payment-settlements.partials._difference', ['mayDecide' => $sight->mayDecide($row->market)])
                @endforeach
            </ul>
            {{ $differences->links() }}
        @endif
    </div>
@endsection
