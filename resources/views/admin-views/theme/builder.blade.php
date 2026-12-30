@extends('layouts.admin.app')
@use('App\Models\ExperiencePage')
@use('App\Services\Theme\PublishValidator')
@use('App\Services\Theme\ShopScreens')
@use('App\Services\Theme\Studio\ThemeStudioWords')
@php($studioWords = ThemeStudioWords::all())
@php($componentWords = $described ?? [])
@php($titleOfPage = fn (string $slug): string => in_array($slug, ExperiencePage::SYSTEM_SLUGS, true) ? $studioWords['pages'][$slug] : (collect($pages)->firstWhere('slug', $slug)['title'] ?? $slug))

@section('title', translate('Theme_Builder'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo/css/builder.css') }}?v={{ @filemtime(public_path('assets/lavkoo/css/builder.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo/css/studio.css') }}?v={{ @filemtime(public_path('assets/lavkoo/css/studio.css')) ?: 1 }}">
@endpush

@section('content')
    @if (!$version)
        <x-k.area name="studio" />
        <div class="content container-fluid">
            <x-k.empty scene="door" :title="translate('no_theme_version_is_available_create_a_theme_first')">
                <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.theme.index') }}">{{ translate('Theme_Management') }}</a></x-slot:action>
            </x-k.empty>
        </div>
    @else
        <div class="tb-app"
             data-version="{{ $version->id }}"
             data-page="{{ $page }}"
             data-channel="{{ $channel }}"
             data-locale-overrides="{{ json_encode($localeOverrides ?? []) }}"
             data-editable="{{ $editable ? 1 : 0 }}"
             data-stamp="{{ $editable ? $stamp : '' }}"
             data-url-add="{{ route('admin.theme.builder.section.add') }}"
             data-url-update="{{ route('admin.theme.builder.section.update') }}"
             data-url-reorder="{{ route('admin.theme.builder.section.reorder') }}"
             data-url-toggle="{{ route('admin.theme.builder.section.toggle') }}"
             data-url-duplicate="{{ route('admin.theme.builder.section.duplicate') }}"
             data-url-delete="{{ route('admin.theme.builder.section.delete') }}"
             data-url-schema="{{ route('admin.theme.builder.section-schema') }}"
             data-url-resources="{{ route('admin.theme.builder.resources', ['storefront' => $selectedStorefront ?? null]) }}"
             data-url-preview-link="{{ route('admin.theme.builder.preview.link') }}"
             data-url-resource-labels="{{ route('admin.theme.builder.resource-labels', ['storefront' => $selectedStorefront ?? null]) }}"
             data-url-link-compose="{{ route('admin.theme.builder.link.compose') }}"
             data-url-block-schema="{{ route('admin.theme.builder.block-schema') }}"
             data-url-block-add="{{ route('admin.theme.builder.block.add') }}"
             data-url-block-update="{{ route('admin.theme.builder.block.update') }}"
             data-url-block-reorder="{{ route('admin.theme.builder.block.reorder') }}"
             data-url-block-toggle="{{ route('admin.theme.builder.block.toggle') }}"
             data-url-block-duplicate="{{ route('admin.theme.builder.block.duplicate') }}"
             data-url-block-delete="{{ route('admin.theme.builder.block.delete') }}"
             data-url-delivery="{{ route('admin.theme.builder.section.delivery-rules') }}">

            {{-- One bar over the room: where one is, how the shop is looked at, and at the end the one lamp. --}}
            <header class="tb-bar">
                <div class="tb-bar__group">
                    <a href="{{ route('admin.theme.index') }}" class="tb-icon-btn" title="{{ translate('back_to_theme_management') }}" aria-label="{{ translate('back_to_theme_management') }}"><x-k.icon name="chevron-start" :size="18" /></a>
                    <span class="tb-brand">
                        <span class="tb-brand__name"><bdi>{{ $theme?->name }}</bdi></span>
                        <span class="tb-brand__state {{ $editable ? 'is-draft' : 'is-live' }}"><i aria-hidden="true"></i>{{ $editable ? translate('draft') : translate('published') }} #{{ $version->id }}</span>
                    </span>
                    {{-- F-15: which storefront is being composed for. Links rather than buttons, for the same reason the channel switcher is links: the storefront decides which
                         theme, which draft and which catalogue exist, and those are the server's answers. It deliberately carries no `version` -- another market's version is not
                         this one's. Rendered only where there is more than one storefront to choose, so a single-market installation is unchanged. --}}
                    @if (!empty($storefrontChoices))
                        <details class="tb-drop">
                            <summary title="{{ translate('storefront') }}"><x-k.icon name="pin" :size="16" /><span>{{ $marketName }}</span><x-k.icon name="chevron-down" :size="14" /></summary>
                            <div class="tb-drop__list" role="group" aria-label="{{ translate('storefront') }}">
                                @foreach ($storefrontChoices as $storefrontCode => $storefrontLabel)
                                    <a class="{{ $storefrontCode === $selectedStorefront ? 'is-active' : '' }}" title="{{ $storefrontLabel }}"
                                       href="{{ route('admin.theme.builder.index', ['page' => $page, 'channel' => $channel, 'storefront' => $storefrontCode]) }}">{{ $storefrontLabel }}</a>
                                @endforeach
                            </div>
                        </details>
                    @endif
                    {{-- The pages this theme has, read from the page table rather than written into the template: home is one page among them, which is the whole point of the
                         page abstraction. A disabled page is still listed for its owner: it is a page they turned off, not a page that stopped existing. --}}
                    <details class="tb-drop">
                        <summary title="{{ translate('pages') }}"><x-k.icon name="file" :size="16" /><span dir="auto">{{ $titleOfPage($page) }}</span><x-k.icon name="chevron-down" :size="14" /></summary>
                        <nav class="tb-drop__list" aria-label="{{ translate('pages') }}">
                            @foreach ($pages as $availablePage)
                                @continue($availablePage['kind'] === ShopScreens::ZONE && $availablePage['slug'] !== $page)
                                <a class="{{ $page === $availablePage['slug'] ? 'is-active' : '' }} {{ $availablePage['enabled'] ? '' : 'is-off' }}"
                                   title="{{ $availablePage['enabled'] ? '' : translate('this_page_is_turned_off') }}"
                                   href="{{ route('admin.theme.builder.index', ['page' => $availablePage['slug'], 'version' => $version->id, 'channel' => $channel]) }}">{{ $titleOfPage($availablePage['slug']) }}</a>
                            @endforeach
                            @if ($editable)
                                <a class="tb-drop__more" href="{{ route('admin.app-builder.pages', ['channel' => $channel]) }}"><x-k.icon name="sliders" :size="16" /> {{ translate('manage_pages') }}</a>
                            @endif
                        </nav>
                    </details>
                </div>

                <div class="tb-bar__group is-eyes">
                    {{-- Which client's eyes to look through. The device buttons change the frame's width; this changes what the page actually consists of, which is a different
                         question and the one a merchant asks before publishing. Links rather than buttons: the channel decides which pages exist and what each one may contain, and
                         those are the server's answers. --}}
                    <div class="tb-seg" role="group" aria-label="{{ translate('channel') }}">
                        <a class="{{ $channel === 'customer_app' ? '' : 'is-active' }}" data-channel="web" title="{{ translate('Website') }}"
                           href="{{ route('admin.theme.builder.index', ['page' => $page, 'version' => $version->id, 'channel' => 'web']) }}">{{ translate('Website') }}</a>
                        <a class="{{ $channel === 'customer_app' ? 'is-active' : '' }}" data-channel="customer_app" title="{{ translate('customer_app') }}"
                           href="{{ route('admin.theme.builder.index', ['page' => $page, 'version' => $version->id, 'channel' => 'customer_app']) }}">{{ translate('App') }}</a>
                    </div>
                    <div class="tb-seg" role="group" aria-label="{{ translate('device_preview') }}">
                        <button type="button" class="is-active" data-device="desktop" title="{{ translate('desktop') }}" aria-label="{{ translate('desktop') }}"><x-k.icon name="desktop" :size="17" /></button>
                        <button type="button" data-device="tablet" title="{{ translate('tablet') }}" aria-label="{{ translate('tablet') }}"><x-k.icon name="tablet" :size="17" /></button>
                        <button type="button" data-device="mobile" title="{{ translate('mobile') }}" aria-label="{{ translate('mobile') }}"><x-k.icon name="smartphone" :size="17" /></button>
                    </div>
                    <div class="tb-seg" id="ts-mode" role="group" aria-label="{{ translate('preview_light_or_dark') }}">
                        <button type="button" data-mode="light" title="{{ translate('look_option_light') }}" aria-label="{{ translate('look_option_light') }}"><x-k.icon name="sun" :size="17" /></button>
                        <button type="button" data-mode="dark" title="{{ translate('look_option_dark') }}" aria-label="{{ translate('look_option_dark') }}"><x-k.icon name="moon" :size="17" /></button>
                    </div>
                    <select id="ts-language" class="ts-language" aria-label="{{ translate('preview_language') }}">
                        @foreach (webConfigList(name: 'language') as $language)
                            @continue(empty($language['status']))
                            <option value="{{ $language['code'] }}" @selected($language['code'] === getDefaultLanguage())>{{ translate($language['name']) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="tb-bar__group is-doing">
                    <span id="tb-status" class="tb-status" aria-live="polite"></span>
                    <button type="button" id="ts-undo" class="tb-icon-btn is-plain" title="{{ translate('undo') }}" aria-label="{{ translate('undo') }}" disabled><x-k.icon name="undo" :size="17" /></button>
                    <button type="button" id="ts-redo" class="tb-icon-btn is-plain" title="{{ translate('redo') }}" aria-label="{{ translate('redo') }}" disabled><x-k.icon name="undo" :size="17" class="ts-turned" /></button>
                    <button type="button" id="tb-refresh" class="tb-icon-btn is-plain" title="{{ translate('refresh_preview') }}" aria-label="{{ translate('refresh_preview') }}"><x-k.icon name="refresh" :size="17" /></button>
                    {{-- The frame beside this is a browser drawing an approximation of a phone. --}}
                    <button type="button" id="tb-onphone" class="tb-icon-btn is-plain" title="{{ translate('open_this_draft_on_your_phone') }}" aria-label="{{ translate('open_this_draft_on_your_phone') }}"><x-k.icon name="qr" :size="17" /></button>
                    @if (!empty($previewUrl))
                        <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="tb-icon-btn is-plain" title="{{ translate('open_in_new_tab') }}" aria-label="{{ translate('open_in_new_tab') }}"><x-k.icon name="arrow-out" :size="17" /></a>
                    @endif
                    @if (session(\App\Services\Theme\StorefrontThemeRenderer::PREVIEW_SESSION_KEY))
                        <a href="{{ route('admin.theme.builder.preview.stop') }}" class="tb-icon-btn is-plain" title="{{ translate('End_preview') }}" aria-label="{{ translate('End_preview') }}"><x-k.icon name="eye-off" :size="17" /></a>
                    @endif
                    @if ($editable)
                        <button type="button" id="tb-publish" class="tb-icon-btn tb-icon-btn--primary">{{ translate('publish') }}</button>
                    @else
                        <a href="{{ route('admin.theme.index') }}" class="tb-icon-btn">{{ translate('versions') }}</a>
                        <form action="{{ route('admin.theme.version.duplicate') }}" method="post">
                            @csrf
                            <input type="hidden" name="version_id" value="{{ $version->id }}">
                            <input type="hidden" name="edit" value="1">
                            <button type="submit" class="tb-icon-btn tb-icon-btn--primary">{{ translate('create_a_draft_to_edit') }}</button>
                        </form>
                    @endif
                </div>
            </header>
            <span class="visually-hidden" id="ts-say" aria-live="assertive"></span>

            {{-- Publishing, where the work happens. It used to be a link out to the version list,
                 which meant leaving the page to do the one thing the page is for — and finding out
                 there that a section was unfinished, with the panel that fixes it two clicks away. --}}
            @if ($editable)
                <div class="tb-publish" id="tb-publish-panel" hidden>
                    <button type="button" class="tb-onphone__close" id="tb-publish-close" aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="16" /></button>
                    <strong>{{ translate('publish_this_version') }}</strong>

                    @if (!empty($publishCheck['blocking']))
                        <p class="tb-publish__stop">
                            {{ strtr(translate('put_:sections_right_before_publishing'), [':sections' => countOf(of: 'section', count: count($publishCheck['blocking']))]) }}.
                            {{ translate('fix_them_and_open_this_page_again') }}
                        </p>
                    @else
                        @php([$demoPictures, $otherWarnings] = collect($publishCheck['warnings'] ?? [])->partition(static fn (array $finding): bool => $finding['reason_key'] === PublishValidator::SHOWS_DEMO_PICTURES))
                        @if ($otherWarnings->isNotEmpty())
                            <p class="tb-publish__warn">
                                {{ strtr(translate('worth_knowing_before_you_publish_:count'), [':count' => count($otherWarnings)]) }}
                            </p>
                        @endif
                        <div id="ts-publish-demo">
                            @include('admin-views.theme.partials._demo-pictures', ['class' => 'tb-publish__warn', 'shown' => $demoPictures->all()])
                        </div>

                        <form method="post" action="{{ route('admin.theme.version.publish') }}">
                            @csrf
                            <input type="hidden" name="version_id" value="{{ $version->id }}">
                            <input type="hidden" name="return_to_builder" value="{{ $page }}">
                            <input type="text" name="change_note" maxlength="300" class="tb-input"
                                   placeholder="{{ translate('what_changed_optional') }}">
                            @include('admin-views.theme.partials._show-to-customers')
                            @include('admin-views.theme.partials._publish-channel', ['fieldClass' => 'tb-input'])
                            <button type="submit" class="k-btn k-btn--primary">{{ translate('publish_now') }}</button>
                        </form>

                        <form method="post" action="{{ route('admin.theme.version.schedule') }}">
                            @csrf
                            <input type="hidden" name="version_id" value="{{ $version->id }}">
                            <input type="hidden" name="return_to_builder" value="{{ $page }}">
                            <label class="k-day"><b class="k-day__said">{{ translate('choose_a_day_and_an_hour') }}</b><x-k.icon name="calendar" :size="16" /><input type="datetime-local" name="publish_at"></label>
                            @include('admin-views.theme.partials._publish-channel', ['fieldClass' => 'tb-input'])
                            <button type="submit" class="k-btn k-btn--secondary">{{ translate('publish_later') }}</button>
                        </form>
                    @endif
                </div>
            @endif

            {{-- Scanned off the screen with the phone in the merchant's hand. The token inside the
                 link expires on its own, so the panel says when — a link that looks permanent and
                 quietly stops working is worse than one that tells you it will. --}}
            <div class="tb-onphone" id="tb-onphone-panel" hidden>
                <button type="button" class="tb-onphone__close" id="tb-onphone-close" aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="16" /></button>
                <strong>{{ translate('open_this_draft_on_your_phone') }}</strong>
                <div class="tb-onphone__qr" id="tb-onphone-qr"></div>
                <input type="text" class="tb-onphone__url" id="tb-onphone-url" readonly dir="ltr">
                <span class="tb-onphone__note" id="tb-onphone-note"></span>
            </div>

            <div class="tb-body">
                {{-- LEFT: page structure --}}
                <aside class="tb-pane tb-pane--rail">
                    <div class="ts-rail-tabs" role="tablist">
                        <button type="button" role="tab" id="ts-tab-sections" aria-selected="true" aria-controls="tb-structure">{{ translate('sections') }} <span class="tb-item__count" id="ts-rows-count">{{ count($structure) }}</span></button>
                        <button type="button" role="tab" id="ts-tab-pages" aria-selected="false" aria-controls="ts-pages">{{ translate('pages') }}</button>
                        <button type="button" role="tab" id="ts-tab-look" aria-selected="false" aria-controls="ts-groups">{{ translate('appearance') }}<span class="ts-count" id="ts-warnings" hidden></span></button>
                    </div>
                    <div class="tb-pane__body ts-look-only">
                        <nav class="ts-groups" id="ts-groups" aria-label="{{ translate('look_and_motion') }}">
                            @foreach (['preset' => 'sparkles', 'colors' => 'palette', 'typography' => 'text', 'layout' => 'grid', 'shape' => 'shapes', 'glass' => 'layers', 'motion' => 'play', 'components' => 'sliders', 'appearance' => 'moon'] as $lookGroup => $lookIcon)
                                <button type="button" data-group="{{ $lookGroup }}"><x-k.icon :name="$lookIcon" :size="18" /> {{ translate('look_group_' . $lookGroup) }}</button>
                            @endforeach
                        </nav>
                    </div>
                    <div class="tb-pane__body ts-pages-only" id="ts-pages">
                        @include('admin-views.theme.partials._studio-pages')
                    </div>
                    <div class="tb-pane__body ts-sections-only" id="tb-structure">
                        @forelse ($structure as $section)
                            <div class="tb-item {{ $section['is_visible'] ? '' : 'is-hidden' }} {{ $section['is_locked'] ? 'is-locked' : '' }}"
                                 draggable="{{ $editable ? 'true' : 'false' }}"
                                 data-id="{{ $section['id'] }}"
                                 data-type="{{ $section['type'] }}"
                                 data-locked="{{ $section['is_locked'] ? 1 : 0 }}"
                                 data-visible="{{ $section['is_visible'] ? 1 : 0 }}"
                                 data-app-safe="{{ empty($section['app_safe']) ? 0 : 1 }}"
                                 data-channels="{{ implode(',', $section['channels'] ?? []) }}"
                                 aria-current="false">
                                <span class="tb-item__grip"><i class="tb-item__bead" aria-hidden="true"></i><x-k.icon name="grip" :size="16" /></span>
                                <span class="tb-item__label" role="button" tabindex="0" @if (is_string($section['settings']['title'] ?? null) && trim($section['settings']['title']) !== '') data-said="{{ $section['settings']['title'] }}" @endif>{{ translate($section['label']) }}</span>
                                {{-- A section can be added, visible, and still show nothing: a coupon
                                     strip with no live coupon, a showcase with no category chosen.
                                     The storefront is right to skip those, but until this badge the
                                     builder gave no hint, so the merchant either thought the theme
                                     was broken or thought the section was there. --}}
                                @if (empty($section['app_safe']) && !$section['is_locked'])
                                    <span class="tb-item__flag tb-item__flag--webonly" title="{{ translate('this_section_renders_on_the_website_only_the_mobile_app_has_no_renderer_for_it') }}"><x-k.icon name="browser" :size="16" /></span>
                                @endif
                                @if (!empty($section['delivery']['scheduled']))
                                    <span class="tb-item__flag tb-item__flag--rules" title="{{ translate('this_section_runs_on_a_schedule') }}"><x-k.icon name="clock" :size="16" /></span>
                                @endif
                                @if (!empty($section['delivery']['targeted']))
                                    <span class="tb-item__flag tb-item__flag--rules" title="{{ translate('this_section_is_limited_to_certain_platforms_or_visitors') }}"><x-k.icon name="filter" :size="16" /></span>
                                @endif
                                @if (($section['readiness']['state'] ?? 'ready') !== 'ready')
                                    <span class="tb-item__flag tb-item__flag--{{ $section['readiness']['state'] }}" data-not-ready
                                          title="{{ translate($section['readiness']['reason_key']) }}">
                                        <x-k.icon :name="$section['readiness']['state'] === 'needs_choice' ? 'edit' : 'eye-off'" :size="16" />
                                    </span>
                                @endif
                                {{-- What this row is worth: how many shoppers got far enough down
                                     the page to see it. A section nobody reaches looks exactly like
                                     a section nobody wants, and only one of those is fixed by
                                     dragging it up. Absent until analytics has measured something,
                                     because a zero would say the opposite of "not counted yet". --}}
                                @if (isset($reach[$section['id']]))
                                    <span class="tb-item__reach" title="{{ translate('shoppers_who_saw_this_section_in_the_last_30_days') }}">
                                        <x-k.icon name="eye" :size="16" /><b class="k-num">{{ $reach[$section['id']] }}</b>
                                    </span>
                                @endif
                                @if (count($section['blocks']))
                                    <span class="tb-item__count">{{ count($section['blocks']) }}</span>
                                @endif
                                @if ($section['is_locked'])
                                    <span class="tb-item__flag" title="{{ translate('what_this_page_does_stays_in_its_place_and_cannot_be_removed') }}"><x-k.icon name="lock" :size="16" /></span>
                                @else
                                <button type="button" class="tb-item__eye" data-action="toggle"
                                        title="{{ translate('show_hide') }}" aria-label="{{ translate('show_hide') }}" {{ $editable ? '' : 'disabled' }}>
                                    <x-k.icon :name="$section['is_visible'] ? 'eye' : 'eye-off'" :size="16" />
                                </button>
                                {{-- Delete lives on the row itself: hiding and removing are different
                                     intentions, and the merchant should not have to hunt for removal. --}}
                                <button type="button" class="tb-item__eye tb-item__trash" data-action="remove"
                                        title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" {{ $editable ? '' : 'disabled' }}>
                                    <x-k.icon name="trash" :size="16" />
                                </button>
                                @endif
                            </div>
                        @empty
                            <p class="tb-empty" id="tb-empty">{{ translate(ShopScreens::has(slug: $page) ? 'what_you_add_stands_above_or_below_what_this_page_does' : 'no_sections_yet_add_your_first_one') }}</p>
                        @endforelse
                    </div>
                    @if ($editable)
                        <div class="tb-pane__foot ts-sections-only">
                            <button type="button" id="tb-open-picker" class="tb-icon-btn tb-icon-btn--primary">
                                <x-k.icon name="plus" :size="16" /> {{ translate('add_section') }}
                            </button>
                            <button type="button" id="ts-paste-below" class="tb-icon-btn" title="{{ translate('paste_the_copied_section') }}" aria-label="{{ translate('paste_the_copied_section') }}"><x-k.icon name="clipboard" :size="16" /></button>
                            @if ($keepsParts)
                                <button type="button" id="ts-keep-page" class="tb-icon-btn" title="{{ translate('keep_this_page_layout') }}" aria-label="{{ translate('keep_this_page_layout') }}"><x-k.icon name="bookmark" :size="16" /></button>
                            @endif
                        </div>
                    @endif
                </aside>

                {{-- CENTER: live storefront --}}
                <main class="tb-canvas">
                    @include('admin-views.theme.partials._studio-place')
                    <div class="tb-canvas__inner">
                        @if (!empty($previewUrl))
                            <div class="tb-stage" data-device="desktop">
                                <div class="tb-loader" id="tb-loader"><span class="tb-loader__light" aria-hidden="true"></span> {{ translate('loading_preview') }}</div>
                                <iframe id="tb-frame" class="tb-frame" src="{{ $previewUrl }}" title="{{ translate('storefront_preview') }}"></iframe>
                            </div>
                        @else
                            <div class="tb-empty">{{ translate('storefront_preview_is_unavailable_here') }}</div>
                        @endif
                    </div>
                    @include('admin-views.theme.partials._studio-notices')
                </main>

                {{-- RIGHT: inspector --}}
                <aside class="tb-pane tb-pane--inspector">
                    <div class="tb-pane__body ts-look-only" id="ts-inspector" aria-live="off"></div>
                    <div class="tb-pane__head ts-sections-only">
                        <span id="tb-inspector-title">{{ translate('settings') }}</span>
                        <input type="search" id="ts-find" class="tb-input" placeholder="{{ translate('find_a_setting') }}" aria-label="{{ translate('find_a_setting') }}">
                    </div>
                    <div class="tb-tabs ts-sections-only" id="tb-tabs" role="tablist" aria-label="{{ translate('settings') }}" hidden>
                        <button type="button" role="tab" aria-selected="true" aria-controls="tb-inspector" data-tab="content" class="is-active">{{ translate('content') }}</button>
                        <button type="button" role="tab" aria-selected="false" aria-controls="tb-inspector" data-tab="design">{{ translate('design') }}</button>
                        <button type="button" role="tab" aria-selected="false" aria-controls="tb-inspector" data-tab="motion">{{ translate('motion') }}</button>
                        <button type="button" role="tab" aria-selected="false" aria-controls="tb-inspector" data-tab="visibility">{{ translate('visibility') }}</button>
                    </div>
                    <div class="tb-pane__body ts-sections-only">
                        <div id="tb-inspector">
                            <p class="tb-hint">{{ translate('select_a_section_on_the_left_or_click_it_directly_in_the_preview') }}</p>
                        </div>
                    </div>
                    <div class="tb-pane__foot ts-sections-only" id="tb-actions" hidden>
                        <button type="button" id="tb-save" class="tb-icon-btn tb-icon-btn--primary">{{ translate('save') }}</button>
                        <button type="button" id="tb-duplicate" class="tb-icon-btn" title="{{ translate('duplicate') }}" aria-label="{{ translate('duplicate') }}"><x-k.icon name="layers" :size="16" /></button>
                        <button type="button" id="tb-delete" class="tb-icon-btn tb-icon-btn--danger" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
                        <button type="button" class="tb-icon-btn" data-move="-1" title="{{ translate('move_up') }}" aria-label="{{ translate('move_up') }}"><x-k.icon name="chevron-up" :size="16" /></button>
                        <button type="button" class="tb-icon-btn" data-move="1" title="{{ translate('move_down') }}" aria-label="{{ translate('move_down') }}"><x-k.icon name="chevron-down" :size="16" /></button>
                        <button type="button" id="ts-copy" class="tb-icon-btn" title="{{ translate('copy_section') }}" aria-label="{{ translate('copy_section') }}"><x-k.icon name="copy" :size="16" /></button>
                        <button type="button" id="ts-paste" class="tb-icon-btn" title="{{ translate('paste_the_copied_section') }}" aria-label="{{ translate('paste_the_copied_section') }}"><x-k.icon name="clipboard" :size="16" /></button>
                        <button type="button" id="ts-keep" class="tb-icon-btn" title="{{ translate('keep_this_section_to_use_again') }}" aria-label="{{ translate('keep_this_section_to_use_again') }}" @disabled(!$keepsParts)><x-k.icon name="bookmark" :size="16" /></button>
                        <button type="button" id="ts-reset-section" class="tb-icon-btn">{{ translate('reset_to_default') }}</button>
                        @if (!empty($copyMarkets))
                            <select id="ts-market" class="ts-language" aria-label="{{ translate('copy_section_to_market') }}">
                                <option value="">{{ translate('copy_section_to_market') }}</option>
                                @foreach ($copyMarkets as $marketCode => $marketName)
                                    <option value="{{ $marketCode }}">{{ $marketName }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                </aside>
            </div>

            {{-- add-section picker --}}
            <div class="tb-overlay" id="tb-picker">
                <div class="tb-dialog" role="dialog" aria-modal="true" aria-labelledby="tb-picker-title">
                    <div class="tb-dialog__head">
                        <span class="tb-dialog__title" id="tb-picker-title">{{ translate('add_a_section') }}</span>
                        <button type="button" class="tb-icon-btn" data-close aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="16" /></button>
                    </div>
                    <div class="ts-shelves" role="tablist" aria-label="{{ translate('add_a_section') }}">
                        <button type="button" role="tab" data-shelf="components" aria-selected="true">{{ translate('components') }}</button>
                        <button type="button" role="tab" data-shelf="ready" aria-selected="false">{{ translate('ready_made') }}</button>
                        <button type="button" role="tab" data-shelf="kept" aria-selected="false">{{ translate('saved_by_your_team') }}</button>
                    </div>
                    <div class="tb-dialog__body" data-shelf-of="components">
                        <div class="ts-sift">
                            <input type="search" id="ts-library-search" class="tb-input" placeholder="{{ translate('search_components') }}" aria-label="{{ translate('search_components') }}">
                            <a class="tb-hint" href="{{ route('admin.theme.builder.components', ['version' => $version->id]) }}">{{ translate('look_at_each_component_alone') }}</a>
                            <label class="ts-check"><input type="checkbox" id="ts-library-app"> {{ translate('only_what_the_app_shows_too') }}</label>
                        </div>
                        <div class="ts-families" id="ts-families" role="group" aria-label="{{ translate('category') }}">
                            <button type="button" data-family="" aria-pressed="true">{{ translate('all') }}</button>
                            @foreach ($sectionCatalogue as $categoryKey => $group)
                                <button type="button" data-family="{{ $categoryKey }}" aria-pressed="false">{{ translate($group['label']) }}</button>
                            @endforeach
                        </div>
                        <p class="tb-hint" id="ts-library-none" hidden>{{ translate('no_component_matches_your_search') }}</p>
                        @foreach ($sectionCatalogue as $categoryKey => $group)
                            <section class="ts-family">
                                <h6 class="tb-cards__group-title">{{ translate($group['label']) }}</h6>
                                <div class="tb-cards">
                                    @foreach ($group['types'] as $key => $definition)
                                        @php($reachesTheApp = in_array('customer_app', $definition['channels'] ?? [], true))
                                        <button type="button" class="tb-card" data-type="{{ $key }}" data-category="{{ $categoryKey }}" data-app="{{ $reachesTheApp ? 1 : 0 }}">
                                            @if (is_file(public_path("assets/lavkoo/components/{$key}.webp")))
                                                <img class="ts-shot" src="{{ dynamicAsset(path: "public/assets/lavkoo/components/{$key}.webp") }}" alt="" loading="lazy" width="480" height="270">
                                            @else
                                                <span class="tb-thumb" data-shape="{{ $definition['preview'] ?? 'block' }}" aria-hidden="true"></span>
                                            @endif
                                            <strong>{{ $componentWords[$definition['label']] }}</strong>
                                            <span>{{ $componentWords[$definition['hint'] ?? $definition['label']] }}</span>
                                            <span class="tb-chips">
                                                <span class="tb-chip {{ $reachesTheApp ? 'tb-chip--app' : 'tb-chip--web' }}">{{ $reachesTheApp ? translate('website_and_app') : translate('web_only') }}</span>
                                                @if (count($definition['variants'] ?? []) > 1)
                                                    <span class="tb-chip tb-chip--variant" title="{{ sideBySide(array_map(fn ($variant) => $studioWords['options'][$variant] ?? $variant, $definition['variants'])) }}">{{ countOf(of: 'style', count: count($definition['variants'])) }}</span>
                                                @endif
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach
                    </div>
                    <div class="tb-dialog__body" data-shelf-of="ready" hidden><div id="ts-ready"></div></div>
                    <div class="tb-dialog__body" data-shelf-of="kept" hidden>
                        @unless ($keepsParts)
                            <p class="tb-hint">{{ translate('saved_sections_need_the_latest_database_update') }}</p>
                        @endunless
                        <div id="ts-kept"></div>
                    </div>
                </div>
            </div>

            @include('admin-views.theme.partials._studio-media')

            @include('admin-views.theme.partials._studio-data', ['words' => $studioWords])

        </div>
    @endif
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/builder.js') }}?v={{ @filemtime(public_path('assets/lavkoo/js/builder.js')) ?: 1 }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/media.js') }}?v={{ @filemtime(public_path('assets/lavkoo/js/media.js')) ?: 1 }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/workshop.js') }}?v={{ @filemtime(public_path('assets/lavkoo/js/workshop.js')) ?: 1 }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/studio.js') }}?v={{ @filemtime(public_path('assets/lavkoo/js/studio.js')) ?: 1 }}"></script>
@endpush
