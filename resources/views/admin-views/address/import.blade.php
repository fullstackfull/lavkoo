@extends('layouts.admin.app')

@section('title', translate('address_import_title'))

@section('content')
    @php
        $stopNow = $report === null ? 1 : ($report['applied'] ? 3 : 2);
        $columns = ['created', 'updated', 'unchanged', 'skipped', 'not_in_file'];
    @endphp
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('address_import_title')" :subtitle="translate('address_import_subtitle')" />
        @include('admin-views.address.partials._tabs', ['active' => 'import'])

        <ol class="k-voyage">
            <li @class(['k-voyage__stop', 'is-here' => $stopNow === 1, 'is-past' => $stopNow > 1])>
                <i aria-hidden="true">1</i>
                <h2>{{ translate('address_import_files') }}</h2>
                <ul class="k-crates">
                    @foreach ($files as $kind => $file)
                        <li @class(['is-broken' => ! $file['readable']])>
                            <x-k.icon :name="['regions' => 'arch', 'cities' => 'pin', 'aliases' => 'quote'][$kind] ?? 'file'" :size="24" />
                            <h3>{{ translate('address_' . $kind) }}</h3>
                            <b class="k-num">{{ $file['readable'] ? number_format($file['rows']) : translate('address_import_unreadable') }}</b>
                            <small dir="ltr">{{ $file['file'] }}</small>
                            @if ($file['source'])<small>@include('admin-views.address.partials._source', ['source' => $file['source']])</small>@endif
                            @if ($file['snapshot_date'])<time datetime="{{ $file['snapshot_date'] }}">{{ dateForItsReaders(date: $file['snapshot_date'], format: 'j F Y') }}</time>@endif
                        </li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ route('admin.address-system.import.preview') }}">@csrf
                    <x-k.button type="submit" :variant="$stopNow === 1 ? 'primary' : 'default'" icon="eye">{{ translate('address_import_preview') }}</x-k.button>
                    <small>{{ translate('address_import_preview_help') }}</small>
                </form>
            </li>

            <li @class(['k-voyage__stop', 'is-here' => $stopNow === 2, 'is-past' => $stopNow > 2])>
                <i aria-hidden="true">2</i>
                <h2>{{ $report ? ($report['applied'] ? translate('address_import_result_applied') : translate('address_import_result_preview')) : translate('what_the_import_would_change') }}</h2>
                @if ($report)
                    <div class="k-manifest">
                        <ul class="k-manifest__key">@foreach ($columns as $column)<li class="is-{{ $column }}"><i aria-hidden="true"></i>{{ translate('address_import_' . $column) }}</li>@endforeach</ul>
                        @foreach (['regions', 'cities', 'aliases'] as $kind)
                            <section>
                                <h3>{{ translate('address_' . $kind) }}</h3>
                                <div class="k-manifest__bar" aria-hidden="true">@foreach ($columns as $column)@if ($report[$kind][$column] > 0)<i class="is-{{ $column }}" style="--k-many: {{ $report[$kind][$column] }}"></i>@endif @endforeach</div>
                                <dl>@foreach ($columns as $column)@if ($report[$kind][$column] > 0)<div><dt>{{ translate('address_import_' . $column) }}</dt><dd class="k-num">{{ number_format($report[$kind][$column]) }}</dd></div>@endif @endforeach</dl>
                            </section>
                        @endforeach
                    </div>
                    @if ($report['notes'] !== [])
                        <x-k.word>
                            <ul class="k-voyage__problems">@foreach ($report['notes'] as $note)<li dir="ltr">{{ $note }}</li>@endforeach</ul>
                        </x-k.word>
                    @endif
                    @if ($report['problems'] !== [])
                        <x-k.word tone="warning">
                            <p><b>{{ translate('address_import_problems') }}</b></p>
                            <ul class="k-voyage__problems">
                                @foreach (array_slice($report['problems'], 0, 20) as $problem)<li dir="ltr">{{ $problem }}</li>@endforeach
                            </ul>
                            @if (count($report['problems']) > 20)<p class="k-num" dir="ltr">+ {{ count($report['problems']) - 20 }}</p>@endif
                        </x-k.word>
                    @endif
                @endif
            </li>

            <li @class(['k-voyage__stop', 'is-here' => $stopNow === 3])>
                <i aria-hidden="true">3</i>
                <h2>{{ translate('address_import_apply') }}</h2>
                @if ($report && ! $report['applied'])
                    <form method="POST" action="{{ route('admin.address-system.import.apply') }}">@csrf
                        <label class="k-ticked"><input class="form-check-input" type="checkbox" name="confirm" value="1" required><span>{{ translate('address_import_confirm') }}</span></label>
                        <x-k.button type="submit" variant="primary" icon="download">{{ translate('address_import_apply') }}</x-k.button>
                    </form>
                @elseif ($report)
                    <x-k.button icon="pin" :href="route('admin.address-system.cities.index')">{{ translate('cities_of_the_addresses') }}</x-k.button>
                @endif
            </li>
        </ol>
    </div>
@endsection
