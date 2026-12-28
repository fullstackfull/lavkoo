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
                <a href="{{ route('admin.theme.builder.index', ['version' => $version->id]) }}" class="tb-icon-btn" title="{{ translate('back_to_the_editor') }}" aria-label="{{ translate('back_to_the_editor') }}"><x-k.icon name="chevron-start" :size="18" /></a>
                <span class="tb-brand">
                    <span class="tb-brand__name"><bdi>{{ translate('component_playground') }}</bdi></span>
                    <span class="tb-brand__state is-draft"><i aria-hidden="true"></i><bdi>{{ $version->theme?->name }} #{{ $version->id }}</bdi></span>
                </span>
            </div>
            <div class="tb-bar__group is-eyes">
                <div class="tb-seg" data-choice="surface" role="group" aria-label="{{ translate('where_it_appears') }}">
                    <button type="button" data-value="" aria-pressed="true">{{ translate('Website') }}</button>
                    <button type="button" data-value="{{ $appSurface }}" aria-pressed="false">{{ translate('customer_app') }}</button>
                </div>
                <div class="tb-seg" data-choice="device" role="group" aria-label="{{ translate('screen_size') }}">
                    @foreach (['desktop' => ['desktop', translate('desktop')], 'tablet' => ['tablet', translate('tablet')], 'mobile' => ['smartphone', translate('mobile')]] as $device => [$icon, $deviceName])
                        <button type="button" data-value="{{ $device }}" aria-pressed="{{ $device === 'desktop' ? 'true' : 'false' }}" title="{{ $deviceName }}" aria-label="{{ $deviceName }}"><x-k.icon :name="$icon" :size="17" /></button>
                    @endforeach
                </div>
                <div class="tb-seg" data-choice="mode" role="group" aria-label="{{ translate('preview_light_or_dark') }}">
                    <button type="button" data-value="light" aria-pressed="true" title="{{ translate('light') }}" aria-label="{{ translate('light') }}"><x-k.icon name="sun" :size="17" /></button>
                    <button type="button" data-value="dark" aria-pressed="false" title="{{ translate('dark') }}" aria-label="{{ translate('dark') }}"><x-k.icon name="moon" :size="17" /></button>
                </div>
                <select id="ts-play-language" class="ts-language" aria-label="{{ translate('preview_language') }}">
                    @foreach (webConfigList(name: 'language') as $language)
                        @if (($language['status'] ?? 1) == 1)
                            <option value="{{ $language['code'] }}" @selected(!empty($language['default']))>{{ translate($language['name']) }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
            <div class="tb-bar__group is-doing">
                <button type="button" class="tb-icon-btn" id="ts-play-again"><x-k.icon name="play" :size="16" /> {{ translate('play_the_motion') }}</button>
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
                <div class="ts-context">
                    <span class="ts-context__dots" aria-hidden="true"></span>
                    <span class="ts-context__place"><b class="ts-at" id="ts-play-shown"></b><span class="ts-at ts-at--note">{{ translate('what_is_tried_here_is_not_kept_and_changes_no_page') }}</span></span>
                </div>
                <div class="tb-canvas__inner">
                    <div class="tb-stage" data-device="desktop"><iframe id="ts-play-frame" class="tb-frame" title="{{ translate('storefront_preview') }}"></iframe></div>
                </div>
                {{-- What it is tried with: as the shop would fill it, with very long words, with nothing chosen. --}}
                <div class="tb-notices">
                    <div class="tb-seg ts-play__states" data-choice="state" role="group" aria-label="{{ translate('state') }}">
                        @foreach (['' => translate('filled_in'), 'long' => translate('long_words'), 'empty' => translate('nothing_chosen')] as $state => $label)
                            <button type="button" data-value="{{ $state }}" aria-pressed="{{ $state === '' ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
            </main>
            <aside class="tb-pane tb-pane--inspector">
                <div class="tb-pane__head"><strong id="ts-play-name"></strong></div>
                <div class="tb-pane__body">
                    <p class="tb-hint" id="ts-play-hint"></p>
                    <div class="tb-chips" id="ts-play-facts"></div>
                    <div id="ts-play-settings"></div>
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
