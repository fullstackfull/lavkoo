@extends('layouts.admin.app')

@section('title', translate('component_playground'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo/css/builder.css') }}?v={{ @filemtime(public_path('assets/lavkoo/css/builder.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo/css/studio.css') }}?v={{ @filemtime(public_path('assets/lavkoo/css/studio.css')) ?: 1 }}">
@endpush

@section('content')
    <div class="tb-app ts-play" id="ts-play">
        <header class="tb-bar">
            <div class="tb-bar__group">
                <a href="{{ route('admin.theme.builder.index', ['version' => $version->id]) }}" class="tb-icon-btn" title="{{ translate('back_to_the_editor') }}" aria-label="{{ translate('back_to_the_editor') }}"><i class="fi fi-rr-angle-left"></i></a>
                <span class="tb-brand">
                    <span class="tb-brand__name">{{ translate('component_playground') }}</span>
                    <span class="tb-chip" dir="auto">{{ $version->theme?->name }} #{{ $version->id }}</span>
                </span>
            </div>
            <div class="tb-bar__group">
                <div class="tb-seg" data-choice="state" role="group" aria-label="{{ translate('state') }}">
                    @foreach (['' => translate('filled_in'), 'long' => translate('long_words'), 'empty' => translate('nothing_chosen')] as $state => $label)
                        <button type="button" data-value="{{ $state }}" aria-pressed="{{ $state === '' ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="tb-seg" data-choice="mode" role="group" aria-label="{{ translate('preview_light_or_dark') }}">
                    <button type="button" data-value="light" aria-pressed="true" title="{{ translate('light') }}" aria-label="{{ translate('light') }}"><i class="fi fi-rr-brightness"></i></button>
                    <button type="button" data-value="dark" aria-pressed="false" title="{{ translate('dark') }}" aria-label="{{ translate('dark') }}"><i class="fi fi-rr-moon"></i></button>
                </div>
                <select id="ts-play-language" class="ts-language" aria-label="{{ translate('preview_language') }}">
                    @foreach (webConfigList(name: 'language') as $language)
                        @if (($language['status'] ?? 1) == 1)
                            <option value="{{ $language['code'] }}" @selected(!empty($language['default']))>{{ strtoupper($language['direction'] ?? 'ltr') }} · {{ $language['name'] }}</option>
                        @endif
                    @endforeach
                </select>
                <div class="tb-seg" data-choice="surface" role="group" aria-label="{{ translate('where_it_appears') }}">
                    <button type="button" data-value="" aria-pressed="true">{{ translate('Website') }}</button>
                    <button type="button" data-value="{{ $appSurface }}" aria-pressed="false">{{ translate('customer_app') }}</button>
                </div>
                <div class="tb-seg" data-choice="device" role="group" aria-label="{{ translate('screen_size') }}">
                    @foreach (['desktop' => ['computer', translate('desktop')], 'tablet' => ['tablet', translate('tablet')], 'mobile' => ['mobile-button', translate('mobile')]] as $device => [$icon, $deviceName])
                        <button type="button" data-value="{{ $device }}" aria-pressed="{{ $device === 'desktop' ? 'true' : 'false' }}" title="{{ $deviceName }}" aria-label="{{ $deviceName }}"><i class="fi fi-rr-{{ $icon }}"></i></button>
                    @endforeach
                </div>
                <button type="button" class="tb-icon-btn" id="ts-play-again" title="{{ translate('play_the_motion') }}" aria-label="{{ translate('play_the_motion') }}"><i class="fi fi-rr-refresh"></i></button>
            </div>
        </header>
        <div class="tb-body">
            <aside class="tb-pane tb-pane--rail">
                <div class="tb-pane__head"><input type="search" id="ts-play-search" class="tb-input" placeholder="{{ translate('search_components') }}" aria-label="{{ translate('search_components') }}"></div>
                <nav class="tb-pane__body ts-play__list" aria-label="{{ translate('components') }}">
                    @foreach ($categories as $category => $label)
                        @php $ofThis = array_filter($components, fn (array $component): bool => $component['category'] === $category); @endphp
                        @if ($ofThis)
                            <h6 class="tb-cards__group-title">{{ $label }}</h6>
                            @foreach ($ofThis as $type => $component)
                                <button type="button" data-type="{{ $type }}">{{ $component['label'] }}</button>
                            @endforeach
                        @endif
                    @endforeach
                </nav>
            </aside>
            <main class="tb-canvas">
                <div class="tb-canvas__inner">
                    <div class="tb-stage" data-device="desktop"><iframe id="ts-play-frame" class="tb-frame" title="{{ translate('storefront_preview') }}"></iframe></div>
                </div>
            </main>
            <aside class="tb-pane tb-pane--inspector">
                <div class="tb-pane__head"><strong id="ts-play-name"></strong></div>
                <div class="tb-pane__body">
                    <p class="tb-hint" id="ts-play-hint"></p>
                    <div class="tb-chips" id="ts-play-facts"></div>
                    <div id="ts-play-settings"></div>
                    <p class="tb-hint">{{ translate('what_is_tried_here_is_not_kept_and_changes_no_page') }}</p>
                </div>
            </aside>
        </div>
    </div>
    <script type="application/json" id="ts-play-data">{!! json_encode([
        'address' => $address, 'surfaceKey' => $surfaceKey, 'components' => $components, 'options' => (object) $options,
        'words' => ['all' => translate('all_side_by_side'), 'web_only' => translate('web_only'), 'website_and_app' => translate('website_and_app')],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/playground.js') }}?v={{ @filemtime(public_path('assets/lavkoo/js/playground.js')) ?: 1 }}"></script>
@endpush
