@extends('layouts.vendor.app')

@section('title', translate('lists_to_fetch'))

@section('content')
    <x-k.area name="catalogue" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('lists_to_fetch')" :subtitle="translate('a_long_list_is_prepared_behind_the_shop_and_waits_here_for_you')" />
        @include('partials._long-sheets', ['fetchedAt' => static fn ($sheet): string => route('vendor.long-sheets.download', ['id' => $sheet->id])])
    </div>
@endsection
