@extends('layouts.admin.app')

@section('title', translate('support_Ticket'))

@section('content')
    <x-k.area name="talk" script />
    <div class="content container-fluid">
        {{-- The first ticket of the list lies open beside it where there is room for both; on a phone the list stands alone. --}}
        <div class="k-parley is-list {{ $ticket ? '' : 'is-alone' }}" data-k-parley>
            @include('admin-views.support-ticket.partials._queue')
            @if ($ticket)@include('admin-views.support-ticket.partials._open')@endif
        </div>
    </div>
@endsection
