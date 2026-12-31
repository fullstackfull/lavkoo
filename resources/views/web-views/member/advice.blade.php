@extends('layouts.member.app')

@section('title', translate('advice_for_my_page'))

@section('content')
    @if ($findings === [])
        <x-k.pane class="k-people__room"><x-k.empty icon="check-circle" :title="translate('the_figures_suggest_nothing_now')" :text="translate('small_figures_say_nothing_so_come_back_when_more_orders_are_there')" /></x-k.pane>
    @else
        @include('admin-views.profiles._advice')
    @endif
    <p class="k-people__how">{{ translate('it_only_suggests_and_nothing_changes_before_you_save_it_yourself') }} {{ translate('who_the_customers_are_is_not_shown_and_a_small_figure_is_hidden_until_it_is_large_enough') }}</p>
@endsection
