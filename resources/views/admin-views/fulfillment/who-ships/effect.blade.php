@extends('layouts.admin.app')

@section('title', translate('what_the_draft_would_change'))

@section('content')
    <x-k.area name="dispatch" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_the_draft_would_change')" :subtitle="translate('made_up_parcels_and_no_customers')" :back="route('admin.fulfillment-providers.who-ships.rules')" :back-label="translate('rules_of_shipping')" />
        <section class="k-pane k-seen">@include('admin-views.fulfillment.who-ships._effect')</section>
    </div>
@endsection
