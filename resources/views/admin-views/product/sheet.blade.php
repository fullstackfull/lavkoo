@extends('layouts.admin.app')

@section('title', translate('sheet_of_products'))

@section('content')
    @include('admin-views.product.partials._sheet')
@endsection
