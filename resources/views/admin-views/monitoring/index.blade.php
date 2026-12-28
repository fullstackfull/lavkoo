@extends('layouts.admin.app')

@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\MonitoringNavigation;
@endphp

@section('title', $section === 'overview' ? translate('monitoring') : translate('monitoring') . ' — ' . translate($meta['label']))

@push('css_or_js')
    @if (in_array($section, MonitoringNavigation::ROOMS_OF_THE_OLD_SHEET, true))
        <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/kohl/css/monitoring.css') }}">
    @endif
@endpush

@section('content')
    <x-k.area name="machine-room" script />
    @php $isWholeHouse = $section === 'overview'; @endphp
    {{-- One house: the verdict, the doors of all rooms with a light on each, and the room that is open. The verdict never changes from room
         to room, so "is the shop alright" stays answered three rooms deep. --}}
    <div class="content container-fluid k mon k-mr" id="monitoring-root"
         data-pulse-url="{{ route('admin.monitoring.pulse') }}"
         data-section="{{ $section }}"
         data-range="{{ $range }}">

        <x-k.page-header :title="translate($isWholeHouse ? 'monitoring' : $meta['label'])" :subtitle="translate($meta['hint'])"
                         :back="$isWholeHouse ? null : route('admin.monitoring.index')" :back-label="translate('monitoring')">
            <x-slot:actions>
                <nav class="k-segments k-mr-range" data-k-segments aria-label="{{ translate('the_time_that_is_looked_at') }}">
                    @foreach ($ranges as $key => $option)
                        <a href="{{ route('admin.monitoring.section', ['section' => $section, 'range' => $key]) }}" @if ($key === $range) aria-current="true" @endif>{{ InWords::range(range: $key) }}</a>
                    @endforeach
                </nav>
            </x-slot:actions>
        </x-k.page-header>

        @unless ($isWholeHouse && ($panel['state'] ?? null) === 'ok')
            @include('admin-views.monitoring.partials._verdict')
            @include('admin-views.monitoring.partials._house')
        @endunless

        <main class="mon-main k-mr__room">
            @if (($panel['state'] ?? null) === 'not_built')
                <x-k.empty icon="settings" :title="translate('this_section_is_not_installed_in_this_build')" :text="$panel['message'] ?? ''" />
            @elseif (($panel['state'] ?? null) === 'failed')
                {{-- A room that failed says so. An empty page would read as "there is no data", a different and much more comforting claim. --}}
                <x-mon.missing state="failed" :title="translate('this_section_could_not_be_built')" :note="$panel['message'] ?? ''" />
            @else
                @includeFirst(
                    ['admin-views.monitoring.sections.' . $section, 'admin-views.monitoring.sections._placeholder'],
                    ['panel' => $panel, 'range' => $range, 'section' => $section, 'permissions' => $permissions]
                )
            @endif
        </main>
    </div>
@endsection
