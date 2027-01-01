@extends('layouts.admin.app')

@section('title', sideBySide([translate('developer_portal'), translate($meta['label'])]))

@php
    use App\Services\DeveloperPortal\WordsOfTheManual as Words;

    $howMany = ['explorer' => $manifest['summary']['api']] + array_intersect_key($manifest['summary']['by_audience'], array_flip(['customer_app', 'vendor_app', 'delivery_app', 'partner']));
@endphp

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid" id="developer-root"
         data-section="{{ $section }}"
         data-endpoint-url="{{ route('admin.developer.endpoint', ['id' => '__ID__']) }}">

        @include('admin-views.partials._session-answer')

        <x-k.page-header :title="translate($meta['label'])" :subtitle="translate($meta['hint'])">
            <x-slot:actions>
                <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.developer.openapi') }}"><x-k.icon name="download" :size="16" /> OpenAPI</a>
                <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.developer.postman') }}"><x-k.icon name="download" :size="16" /> Postman</a>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-manual">
            {{-- The contents of the manual. What this shop cannot do stays in it with the reason, so that nobody looks for it elsewhere. --}}
            <aside class="k-manual__contents k-pane">
                <button type="button" class="k-manual__here" data-k-turns="manual-contents" aria-expanded="false" aria-controls="manual-contents">
                    <span>{{ translate($meta['label']) }}</span><x-k.icon name="chevron-down" />
                </button>
                <nav id="manual-contents" aria-label="{{ translate('developer_portal_sections') }}">
                    @foreach ($navigation as $group)
                        <h2>{{ translate($group['label']) }}</h2>
                        <ul>
                            @foreach ($group['sections'] as $key => $item)
                                <li>
                                    @if ($item['available'])
                                        <a href="{{ route('admin.developer.section', ['section' => $key]) }}" @if ($key === $section) aria-current="page" @endif>
                                            <span>{{ translate($item['label']) }}</span>
                                            @isset($howMany[$key])<i aria-hidden="true"></i><b class="k-num">{{ number_format($howMany[$key]) }}</b>@endisset
                                        </a>
                                    @else
                                        <span class="is-shut">{{ translate($item['label']) }}<small>{{ translate('not_available_on_this_installation') }}</small></span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </nav>
                <footer class="k-manual__read">
                    <button type="button" class="k-manual__base" dir="ltr" data-k-copy="{{ $manifest['base_url'] }}" data-k-copied="{{ translate('Copied') }}" aria-label="{{ translate('copy') }}"><code>{{ $manifest['base_url'] }}</code><x-k.icon name="copy" :size="15" /></button>
                    <form action="{{ route('admin.developer.refresh') }}" method="POST">
                        @csrf
                        <time datetime="{{ $manifest['generated_at'] }}">{{ translate('read_from_the_shop') }} {{ \Carbon\Carbon::parse($manifest['generated_at'])->diffForHumans() }}@if ($manifest['app_version']) <bdi>v{{ $manifest['app_version'] }}</bdi>@endif</time>
                        <button type="submit" class="k-round" title="{{ translate('read_it_again') }}" aria-label="{{ translate('read_it_again') }}"><x-k.icon name="refresh" :size="16" /></button>
                    </form>
                </footer>
            </aside>

            <div class="k-manual__page">
                @includeFirst(
                    ['admin-views.telemetry.developer.' . $section, 'admin-views.telemetry.developer._placeholder'],
                    ['data' => $data, 'section' => $section, 'meta' => $meta, 'manifest' => $manifest]
                )
            </div>
        </div>
    </div>
@endsection
