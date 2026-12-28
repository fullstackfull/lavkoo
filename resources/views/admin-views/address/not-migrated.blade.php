@extends('layouts.admin.app')

@section('title', translate('address_system'))

@section('content')
    @php
        $pending = array_keys(array_filter($migrations, static fn (bool $done): bool => ! $done));
    @endphp
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('address_system')" />

        <section class="k-groundwork">
            <x-k.scene name="hourglass" :height="150" />
            <div>
                <h2>{{ translate('address_not_migrated') }}</h2>
                <p>{{ translate('address_not_migrated_help') }}</p>
            </div>
            <ul class="k-needs">
                @foreach ($migrations as $migration => $done)
                    <li @class(['is-met' => $done])>
                        <x-k.badge :tone="$done ? 'success' : 'warning'">{{ $done ? translate('address_migration_done') : translate('address_migration_pending') }}</x-k.badge>
                        <code dir="ltr">{{ $migration }}</code>
                    </li>
                @endforeach
            </ul>
            @if ($pending !== [])
                <pre dir="ltr">php artisan migrate @foreach ($pending as $migration)\
    --path=database/migrations/{{ $migration }}.php @endforeach</pre>
            @endif
        </section>
    </div>
@endsection
