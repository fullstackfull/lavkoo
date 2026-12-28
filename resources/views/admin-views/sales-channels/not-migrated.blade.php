@extends('layouts.admin.app')

@section('title', translate('Sales_Channels'))

@section('content')
    <x-k.area name="channels" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Sales_Channels')" />

        <section class="k-nowire">
            <x-k.scene name="rings_apart" :height="170" />
            <h2>{{ translate('sales_channels_not_migrated') }}</h2>
            <p>{{ translate('sales_channels_not_migrated_help') }}</p>
            <pre dir="ltr">php artisan migrate @foreach ($migrations as $migration)\
    --path=database/migrations/{{ $migration }}.php @endforeach</pre>
        </section>
    </div>
@endsection
