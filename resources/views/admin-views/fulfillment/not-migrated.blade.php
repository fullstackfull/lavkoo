@extends('layouts.admin.app')

@section('title', translate('Fulfillment_Providers'))

@section('content')
    <x-k.area name="supply" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Fulfillment_Providers')" />
        <section class="k-pane k-harbour__none">
            @include('admin-views.fulfillment.partials._rings', ['joined' => false])
            <h2>{{ translate('fulfillment_not_migrated') }}</h2>
            <p>{{ translate('fulfillment_not_migrated_help') }}</p>
            <pre dir="ltr">php artisan migrate @foreach ($migrations ?? [] as $migration)\
    --path=database/migrations/{{ $migration }}.php @endforeach</pre>
        </section>
    </div>
@endsection
