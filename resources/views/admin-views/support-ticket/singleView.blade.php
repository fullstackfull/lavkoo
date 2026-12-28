@extends('layouts.admin.app')

@section('title', $ticket['subject'] ?: translate('support_ticket'))

@section('content')
    <x-k.area name="talk" script />
    <div class="content container-fluid">
        <div class="k-parley is-one" data-k-parley>
            @include('admin-views.support-ticket.partials._queue')
            @include('admin-views.support-ticket.partials._open')
        </div>
    </div>
@endsection
