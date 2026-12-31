@extends('layouts.member.app')

@section('title', translate('what_i_earn'))

@php use App\Services\Profiles\Commission\CommissionWords; @endphp
@section('content')
    <section class="k-pane k-night k-stage k-far" aria-label="{{ translate('what_i_earn') }}">
        @if ($isTrial)@include('admin-views.creator-commissions._trial')@endif
        @include('admin-views.creator-commissions._figures')
        <p class="k-brought__since">{{ $isTrial ? translate('the_shop_only_tries_out_how_this_would_be_and_owes_nothing') : translate('expected_may_still_change_when_goods_come_back_and_only_what_is_approved_is_paid') }}</p>
    </section>

    <x-k.pane class="k-people__room" :title="translate('what_it_came_from')">
        @if ($lines->isEmpty())
            <x-k.empty icon="coins" :title="translate('nothing_is_earned_yet')" :text="translate('it_stands_here_when_somebody_buys_by_your_link_or_coupon')" />
        @else
            <ul class="k-due">
                @foreach ($lines as $line)
                    <li @class(['is-lost' => $line->left() <= 0])>
                        <span><b dir="auto">{{ $line->product?->nameForItsReader() ?? translate('a_product_that_is_gone') }}</b><small>{{ dateForItsReaders($line->judged_at, 'F Y') }}</small></span>
                        <b class="k-num k-due__sum">{{ amountWithCode(amount: $line->left(), currencyCode: $line->currency) }}</b>
                        <span @class(['k-people__state', 'is-shown' => $line->approved_at !== null])>{{ CommissionWords::stateForThem($line->status) }}</span>
                    </li>
                @endforeach
            </ul>
            {!! $lines->links() !!}
        @endif
    </x-k.pane>

    @if ($statements->isNotEmpty())
        <x-k.pane class="k-people__room" :title="translate('payments')">
            <ul class="k-due">@foreach ($statements as $statement)<li><span><b>{{ dateForItsReaders($statement->paid_on, 'j F Y') }}</b><small><bdi dir="ltr">{{ $statement->reference }}</bdi></small></span><b class="k-num k-due__sum">{{ amountWithCode(amount: $statement->to_pay, currencyCode: $statement->currency) }}</b></li>@endforeach</ul>
        </x-k.pane>
    @endif

    <p class="k-people__how">{{ translate('who_the_customers_are_is_not_shown') }}</p>
@endsection
