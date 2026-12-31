@php($say = \App\Services\Installation\OpeningWords::for(request: request()))
@extends('layouts.blank', ['step' => 4])

@section('title', $say('bring_in_the_data'))

@section('content')
    <h1>{{ $say('bring_in_the_data') }}</h1>

    @if (!($isDataThere ?? true))
        <p class="k-opening__said is-bad" role="alert">{{ $say('the_file_with_the_data_of_a_new_shop_is_missing') }}</p>
        <a href="{{ route('step4') }}" class="k-entry__button">{{ $say('look_for_the_file_again') }}</a>
    @elseif (session()->has('error'))
        <p class="k-opening__said is-bad" role="alert">{{ $say('the_database_is_not_empty_delete_everything') }}</p>
        <a href="{{ route('force-import-sql') }}" class="k-entry__button k-opening__danger action-installation-show-loader">{{ $say('delete_everything_and_bring_in_the_data') }}</a>
    @else
        <p class="k-entry__lead">{{ $say('the_database_is_connected_one_press_fills_it') }}</p>
        <a href="{{ route('import_sql') }}" class="k-entry__button action-installation-show-loader">{{ $say('bring_in_the_data') }}</a>
    @endif

    <div id="loading" class="k-opening__busy" role="status" hidden><span aria-hidden="true"></span><p>{{ $say('the_shelves_are_being_filled_leave_this_page_open') }}</p></div>
@endsection
