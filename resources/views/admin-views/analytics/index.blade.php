@extends('layouts.admin.app')

@section('title', sideBySide([$question, translate('analytics')]))

@php use App\Services\Analytics\Reporting\Window; @endphp

@section('content')
    <x-k.area name="analytics" script />
    <div class="content container-fluid k k-visits" id="analytics-root"
         data-section="{{ $section }}"
         data-live-url="{{ route('admin.analytics.live-feed') }}">

        @include('admin-views.partials._session-answer')

        <x-k.page-header :title="$question" :subtitle="translate($meta['hint'])">
            <x-slot:actions>
                @unless (in_array($section, ['live', 'settings', 'retention', 'buyers'], true))
                <div class="k-visits__when">
                    <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('period') }}">
                        @foreach ($ranges as $key => $days)
                            <a href="{{ route('admin.analytics.section', ['section' => $section, 'range' => $key]) }}" @if ($window->key === $key) aria-current="true" @endif>{{ translate(Window::make($key)->label()) }}</a>
                        @endforeach
                    </div>
                    @include('admin-views.analytics.partials._between-days')
                </div>
                @endunless
            </x-slot:actions>
        </x-k.page-header>

        <x-k.way :label="translate('analytics_sections')">
            @foreach ($navigation as $group)
                @foreach ($group['sections'] as $key => $item)
                    <x-k.way-to :href="route('admin.analytics.section', ['section' => $key, ...$window->asked()])" :open="$key === $section">{{ translate($item['label']) }}</x-k.way-to>
                @endforeach
            @endforeach
        </x-k.way>

        @includeWhen($health['state'] !== 'healthy', 'admin-views.analytics.partials._not-collecting')
        @includeWhen(!in_array($section, ['live', 'settings', 'retention', 'buyers'], true), 'admin-views.analytics.partials._of-when')

        <div class="k-visits__body">
            @includeFirst(
                ['admin-views.analytics.sections.' . $section, 'admin-views.analytics.sections._placeholder'],
                ['data' => $data, 'window' => $window, 'section' => $section, 'meta' => $meta, 'health' => $health]
            )
        </div>
    </div>
@endsection
