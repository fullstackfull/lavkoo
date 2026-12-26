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
        <div class="content container-fluid">
            <div class="alert alert-info">
                {{ translate('no_theme_version_is_available_create_a_theme_first') }}
                <a href="{{ route('admin.theme.index') }}">{{ translate('Theme_Management') }}</a>
            </div>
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

            <header class="tb-bar">
                <div class="tb-bar__group">
                    <a href="{{ route('admin.theme.index') }}" class="tb-icon-btn" title="{{ translate('back_to_theme_management') }}">
                        <i class="fi fi-rr-angle-left"></i>
                    </a>
                    <span class="tb-brand">
                        <span class="tb-brand__name" dir="auto">{{ $theme?->name }}</span>
                        <span class="tb-chip {{ $editable ? 'tb-chip--draft' : 'tb-chip--live' }}">
                            {{ $editable ? translate('draft') : translate('published') }} #{{ $version->id }}
                        </span>
                    </span>
                    {{-- F-15: which storefront is being composed for. Links rather than buttons, for the same reason the channel
                         switcher below is links: the storefront decides which theme, which draft and which catalogue exist, and those
                         are the server's answers. It deliberately carries no `version` -- another market's version is not this one's.
                         Rendered only where there is more than one storefront to choose, so a single-market installation is unchanged. --}}
                    @if (!empty($storefrontChoices))
                        <div class="tb-seg" role="group" aria-label="{{ translate('storefront') }}">
                            @foreach ($storefrontChoices as $storefrontCode => $storefrontLabel)
                                <a class="{{ $storefrontCode === $selectedStorefront ? 'is-active' : '' }}"
                                   title="{{ $storefrontLabel }}"
                                   href="{{ route('admin.theme.builder.index', ['page' => $page, 'channel' => $channel, 'storefront' => $storefrontCode]) }}">
                                    {{ $storefrontCode }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="tb-bar__group is-grow justify-content-center">
                    {{-- The pages this theme has, read from the page table rather than written
                         into the template: home is one page among them, which is the whole point
                         of the page abstraction. A disabled page is still listed for its owner —
                         it is a page they turned off, not a page that stopped existing. --}}
                    <nav class="tb-seg">
                        @foreach ($pages as $availablePage)
                            @continue($availablePage['kind'] === ShopScreens::ZONE && $availablePage['slug'] !== $page)
                            <a class="{{ $page === $availablePage['slug'] ? 'is-active' : '' }} {{ $availablePage['enabled'] ? '' : 'is-off' }}"
                               title="{{ $availablePage['enabled'] ? '' : translate('this_page_is_turned_off') }}"
                               href="{{ route('admin.theme.builder.index', ['page' => $availablePage['slug'], 'version' => $version->id, 'channel' => $channel]) }}">
                                {{ $titleOfPage($availablePage['slug']) }}
                            </a>
                        @endforeach
                        @if ($editable)
                            <a href="{{ route('admin.app-builder.pages', ['channel' => $channel]) }}"
                               title="{{ translate('manage_pages') }}"><i class="fi fi-rr-settings-sliders"></i></a>
                        @endif
                    </nav>
                </div>

                <div class="tb-bar__group">
                    <span id="tb-status" class="tb-status" aria-live="polite"></span>
                    <div class="tb-seg" role="group" aria-label="{{ translate('undo_and_redo') }}">
                        <button type="button" id="ts-undo" title="{{ translate('undo') }}" aria-label="{{ translate('undo') }}" disabled><i class="fi fi-rr-undo"></i></button>
                        <button type="button" id="ts-redo" title="{{ translate('redo') }}" aria-label="{{ translate('redo') }}" disabled><i class="fi fi-rr-redo"></i></button>
                    </div>
                    <div class="tb-seg" id="ts-mode" role="group" aria-label="{{ translate('preview_light_or_dark') }}">
                        <button type="button" data-mode="light" title="{{ translate('look_option_light') }}" aria-label="{{ translate('look_option_light') }}"><i class="fi fi-rr-sun"></i></button>
                        <button type="button" data-mode="dark" title="{{ translate('look_option_dark') }}" aria-label="{{ translate('look_option_dark') }}"><i class="fi fi-rr-moon"></i></button>
                    </div>
                    <select id="ts-language" class="ts-language" aria-label="{{ translate('preview_language') }}">
                        @foreach (webConfigList(name: 'language') as $language)
                            @continue(empty($language['status']))
                            <option value="{{ $language['code'] }}" @selected($language['code'] === getDefaultLanguage())>{{ strtoupper($language['direction'] ?? 'ltr') }} · {{ translate($language['name']) }}</option>
                        @endforeach
                    </select>
                    {{-- Which client's eyes to look through. The device buttons change the frame's
                         width; this changes what the page actually consists of, which is a
                         different question and the one a merchant asks before publishing. --}}
                    <div class="tb-seg" role="group" aria-label="{{ translate('channel') }}">
                        {{-- Links rather than buttons: the channel decides which pages exist and
                             what each one may contain, and those are the server's answers. --}}
                        <a class="{{ $channel === 'customer_app' ? '' : 'is-active' }}" data-channel="web"
                           title="{{ translate('Website') }}"
                           href="{{ route('admin.theme.builder.index', ['page' => $page, 'version' => $version->id, 'channel' => 'web']) }}"><i class="fi fi-rr-globe"></i></a>
                        <a class="{{ $channel === 'customer_app' ? 'is-active' : '' }}" data-channel="customer_app"
                           title="{{ translate('customer_app') }}"
                           href="{{ route('admin.theme.builder.index', ['page' => $page, 'version' => $version->id, 'channel' => 'customer_app']) }}"><i class="fi fi-rr-mobile-notch"></i></a>
                    </div>
                    <div class="tb-seg" role="group" aria-label="{{ translate('device_preview') }}">
                        <button type="button" class="is-active" data-device="desktop" title="{{ translate('desktop') }}"><i class="fi fi-rr-computer"></i></button>
                        <button type="button" data-device="tablet" title="{{ translate('tablet') }}"><i class="fi fi-rr-tablet"></i></button>
                        <button type="button" data-device="mobile" title="{{ translate('mobile') }}"><i class="fi fi-rr-mobile-button"></i></button>
                    </div>
                    <button type="button" id="tb-refresh" class="tb-icon-btn" title="{{ translate('refresh_preview') }}"><i class="fi fi-rr-refresh"></i></button>
                    {{-- The frame beside this is a browser drawing an approximation of a phone. --}}
                    <button type="button" id="tb-onphone" class="tb-icon-btn" title="{{ translate('open_this_draft_on_your_phone') }}">
                        <i class="fi fi-rr-qrcode"></i>
                    </button>
                    @if (!empty($previewUrl))
                        <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="tb-icon-btn" title="{{ translate('open_in_new_tab') }}">
                            <i class="fi fi-rr-arrow-up-right-from-square"></i>
                        </a>
                    @endif
                    @if (session(\App\Services\Theme\StorefrontThemeRenderer::PREVIEW_SESSION_KEY))
                        <a href="{{ route('admin.theme.builder.preview.stop') }}" class="tb-icon-btn">{{ translate('End_preview') }}</a>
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

            <div class="ts-context" role="group" aria-label="{{ translate('what_you_are_editing') }}">
                <span class="ts-at ts-at--{{ $editable ? 'draft' : 'live' }}">{{ $editable ? translate('draft_customers_do_not_see_it') : translate('published_version_read_only') }}</span>
                <span class="ts-at"><i class="fi fi-rr-marker"></i>{{ $marketName }}</span>
                <span class="ts-at"><i class="fi fi-rr-document"></i><span dir="auto">{{ $titleOfPage($page) }}</span></span>
                <span class="ts-at" id="ts-at-section" hidden></span>
                <span class="ts-at" id="ts-at-app" hidden></span>
                @if ($look['inherits'] ?? false)
                    <span class="ts-at"><i class="fi fi-rr-link-alt"></i>{{ translate('look_inherited_from_the_global_brand') }}</span>
                @endif
                @if ($channel === 'customer_app')
                    <span class="ts-at ts-at--note">{{ translate('what_the_app_is_sent_drawn_here_by_the_website') }}</span>
                @endif
                <span class="ts-at ts-at--unsaved">{{ translate('unsaved_changes') }}</span>
            </div>
            <span class="visually-hidden" id="ts-say" aria-live="assertive"></span>

            {{-- Publishing, where the work happens. It used to be a link out to the version list,
                 which meant leaving the page to do the one thing the page is for — and finding out
                 there that a section was unfinished, with the panel that fixes it two clicks away. --}}
            @if ($editable)
                <div class="tb-publish" id="tb-publish-panel" hidden>
                    <button type="button" class="tb-onphone__close" id="tb-publish-close" aria-label="{{ translate('close') }}">&times;</button>
                    <strong>{{ translate('publish_this_version') }}</strong>

                    @if (!empty($publishCheck['blocking']))
                        <p class="tb-publish__stop">
                            {{ count($publishCheck['blocking']) }} {{ translate('sections_are_not_ready_to_publish') }}.
                            {{ translate('fix_them_above_and_reload') }}
                        </p>
                    @else
                        @php([$demoPictures, $otherWarnings] = collect($publishCheck['warnings'] ?? [])->partition(static fn (array $finding): bool => $finding['reason_key'] === PublishValidator::SHOWS_DEMO_PICTURES))
                        @if ($otherWarnings->isNotEmpty())
                            <p class="tb-publish__warn">
                                {{ count($otherWarnings) }} {{ translate('things_worth_knowing_before_you_publish') }}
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
                            <input type="datetime-local" name="publish_at" class="tb-input">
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
                <button type="button" class="tb-onphone__close" id="tb-onphone-close" aria-label="{{ translate('close') }}">&times;</button>
                <strong>{{ translate('open_this_draft_on_your_phone') }}</strong>
                <div class="tb-onphone__qr" id="tb-onphone-qr"></div>
                <input type="text" class="tb-onphone__url" id="tb-onphone-url" readonly dir="ltr">
                <span class="tb-onphone__note" id="tb-onphone-note"></span>
            </div>

            <div id="ts-notices">
            {{-- Go-live checklist: composing sections changes nothing for customers until a
                 version is published. The way there is one click, right here. --}}
            @if ($goLive && !$goLive['live'])
                <div class="tb-golive">
                    <i class="fi fi-rr-rocket-lunch"></i>
                    <div class="tb-golive__body">
                        <strong>{{ translate('this_design_is_not_live_yet') }}</strong>
                        <span>{{ translate('publish_this_version_to_show_its_sections_and_colours_to_customers') }}</span>
                    </div>
                    <div class="tb-golive__actions">
                        @if (!$goLive['active'] && $goLive['published'])
                            <form method="post" action="{{ route('admin.theme.activate') }}">
                                @csrf
                                <input type="hidden" name="id" value="{{ $theme->id }}">
                                <input type="hidden" name="return_to_builder" value="{{ $page }}">
                                <button type="submit" class="k-btn k-btn--secondary">{{ translate('show_it_to_customers') }}</button>
                            </form>
                        @endif
                        @if ($editable)
                            <form method="post" action="{{ route('admin.theme.version.publish') }}">
                                @csrf
                                <input type="hidden" name="version_id" value="{{ $version->id }}">
                                <input type="hidden" name="return_to_builder" value="{{ $page }}">
                                @include('admin-views.theme.partials._show-to-customers')
                                <button type="submit" class="k-btn k-btn--primary">{{ translate('publish_this_version') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            {{-- What would stop this version going live. Publishing is refused while any of these
                 stands, so it is said here — next to the sections it names — rather than as a
                 rejection on the way out. --}}
            @if (!empty($publishCheck['blocking']))
                <div class="tb-compat tb-compat--stop">
                    <i class="fi fi-rr-triangle-warning"></i>
                    <div>
                        <strong>{{ translate('this_version_cannot_be_published_yet') }}</strong>
                        <ul>
                            @foreach ($publishCheck['blocking'] as $finding)
                                <li>
                                    @if ($finding['section_id'] && $finding['page'] === $page)
                                        <button type="button" class="tb-jump" data-tb-jump="{{ $finding['section_id'] }}">{{ translate($finding['label']) }}</button>
                                    @else
                                        {{ translate($finding['label']) }}
                                        @if ($finding['page'] !== $page)<span class="tb-compat__where">({{ translateIfKnown($finding['page']) }})</span>@endif
                                    @endif
                                    — {{ translate($finding['reason_key']) }}. {{ translate($finding['fix_key']) }}.
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            {{-- App coverage: which of this version's sections the customer app cannot draw. Shown
                 while the merchant can still act on it (swap the section, or accept the web-only
                 gap knowingly) rather than discovered on a shopper's phone. --}}
            @if (!empty($compatibility['withheld']))
                <details class="tb-compat">
                    <summary>
                        <i class="fi fi-rr-mobile-notch"></i>
                        <strong>
                            {{ translate('the_mobile_app_will_show') }}
                            {{ $compatibility['app_supported'] }} / {{ $compatibility['sections'] }}
                            {{ translate('of_this_versions_sections') }}
                        </strong>
                    </summary>
                    <div>
                        {{ translate('these_render_on_the_website_only') }}:
                        <ul>
                            @foreach ($compatibility['withheld'] as $gap)
                                <li>
                                    {{ translate($gap['label']) }}@if($gap['count'] > 1) ×{{ $gap['count'] }}@endif
                                    — {{ translate($gap['reason']) }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </details>
            @endif

            @if (!empty($bannerGaps) && $editable)
                <div class="tb-gap-note" id="tb-gap-note">
                    <i class="fi fi-rr-triangle-warning"></i>
                    <div class="tb-gap-note__body">
                        <strong>{{ translate('some_of_your_published_banners_will_not_show_on_this_composed_home_page') }}</strong>
                        <span>{{ translate('a_composed_home_replaces_the_built_in_page_add_a_banners_from_dashboard_section_for_each_type_you_still_want') }}</span>
                    </div>
                    <div class="tb-gap-note__actions">
                        @foreach ($bannerGaps as $gap)
                            <button type="button" class="k-btn k-btn--secondary tb-gap-add"
                                    data-banner-type="{{ $gap['type'] }}"
                                    data-layout="{{ $gap['type'] === 'Main Banner' ? 'carousel' : 'grid' }}">
                                <i class="fi fi-rr-plus"></i>
                                {{ $gap['label'] }} ({{ $gap['count'] }})
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
            </div>

            <div class="tb-body">
                {{-- LEFT: page structure --}}
                <aside class="tb-pane tb-pane--rail">
                    <div class="ts-rail-tabs" role="tablist">
                        <button type="button" role="tab" id="ts-tab-sections" aria-selected="true" aria-controls="tb-structure">{{ translate('sections') }} <span class="tb-item__count" id="ts-rows-count">{{ count($structure) }}</span></button>
                        <button type="button" role="tab" id="ts-tab-pages" aria-selected="false" aria-controls="ts-pages">{{ translate('pages') }}</button>
                        <button type="button" role="tab" id="ts-tab-look" aria-selected="false" aria-controls="ts-groups">{{ translate('look_and_motion') }}<span class="ts-count" id="ts-warnings" hidden></span></button>
                    </div>
                    <div class="tb-pane__body ts-look-only">
                        <nav class="ts-groups" id="ts-groups" aria-label="{{ translate('look_and_motion') }}">
                            @foreach (['preset' => 'magic-wand', 'colors' => 'palette', 'typography' => 'text', 'layout' => 'apps', 'shape' => 'square', 'glass' => 'layers', 'motion' => 'play', 'components' => 'settings-sliders', 'appearance' => 'moon'] as $lookGroup => $lookIcon)
                                <button type="button" data-group="{{ $lookGroup }}"><i class="fi fi-rr-{{ $lookIcon }}"></i> {{ translate('look_group_' . $lookGroup) }}</button>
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
                                <span class="tb-item__grip"><i class="fi fi-rr-menu-burger"></i></span>
                                <span class="tb-item__label" role="button" tabindex="0" @if (is_string($section['settings']['title'] ?? null) && trim($section['settings']['title']) !== '') data-said="{{ $section['settings']['title'] }}" @endif>{{ translate($section['label']) }}</span>
                                {{-- A section can be added, visible, and still show nothing: a coupon
                                     strip with no live coupon, a showcase with no category chosen.
                                     The storefront is right to skip those, but until this badge the
                                     builder gave no hint, so the merchant either thought the theme
                                     was broken or thought the section was there. --}}
                                @if (empty($section['app_safe']) && !$section['is_locked'])
                                    <span class="tb-item__flag tb-item__flag--webonly" title="{{ translate('this_section_renders_on_the_website_only_the_mobile_app_has_no_renderer_for_it') }}"><i class="fi fi-rr-browser"></i></span>
                                @endif
                                @if (!empty($section['delivery']['scheduled']))
                                    <span class="tb-item__flag tb-item__flag--rules" title="{{ translate('this_section_runs_on_a_schedule') }}"><i class="fi fi-rr-clock"></i></span>
                                @endif
                                @if (!empty($section['delivery']['targeted']))
                                    <span class="tb-item__flag tb-item__flag--rules" title="{{ translate('this_section_is_limited_to_certain_platforms_or_visitors') }}"><i class="fi fi-rr-filter"></i></span>
                                @endif
                                @if (($section['readiness']['state'] ?? 'ready') !== 'ready')
                                    <span class="tb-item__flag tb-item__flag--{{ $section['readiness']['state'] }}"
                                          title="{{ translate($section['readiness']['reason_key']) }}">
                                        <i class="fi {{ $section['readiness']['state'] === 'needs_choice' ? 'fi-rr-pencil' : 'fi-rr-eye-crossed' }}"></i>
                                    </span>
                                @endif
                                {{-- What this row is worth: how many shoppers got far enough down
                                     the page to see it. A section nobody reaches looks exactly like
                                     a section nobody wants, and only one of those is fixed by
                                     dragging it up. Absent until analytics has measured something,
                                     because a zero would say the opposite of "not counted yet". --}}
                                @if (isset($reach[$section['id']]))
                                    <span class="tb-item__reach" title="{{ translate('shoppers_who_saw_this_section_in_the_last_30_days') }}">
                                        <i class="fi fi-rr-eye"></i>{{ $reach[$section['id']] }}
                                    </span>
                                @endif
                                @if (count($section['blocks']))
                                    <span class="tb-item__count">{{ count($section['blocks']) }}</span>
                                @endif
                                @if ($section['is_locked'])
                                    <span class="tb-item__flag" title="{{ translate('what_this_page_does_stays_in_its_place_and_cannot_be_removed') }}"><i class="fi fi-rr-lock"></i></span>
                                @else
                                <button type="button" class="tb-item__eye" data-action="toggle"
                                        title="{{ translate('show_hide') }}" aria-label="{{ translate('show_hide') }}" {{ $editable ? '' : 'disabled' }}>
                                    <i class="fi {{ $section['is_visible'] ? 'fi-rr-eye' : 'fi-rr-eye-crossed' }}"></i>
                                </button>
                                {{-- Delete lives on the row itself: hiding and removing are different
                                     intentions, and the merchant should not have to hunt for removal. --}}
                                <button type="button" class="tb-item__eye tb-item__trash" data-action="remove"
                                        title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" {{ $editable ? '' : 'disabled' }}>
                                    <i class="fi fi-rr-trash"></i>
                                </button>
                                @endif
                            </div>
                        @empty
                            <p class="tb-empty" id="tb-empty">{{ translate(ShopScreens::has(slug: $page) ? 'what_you_add_stands_above_or_below_what_this_page_does' : 'no_sections_yet_add_your_first_one') }}</p>
                        @endforelse
                    </div>
                    @if ($editable)
                        <div class="tb-pane__foot ts-sections-only">
                            <button type="button" id="tb-open-picker" class="tb-icon-btn tb-icon-btn--primary w-100 justify-content-center">
                                <i class="fi fi-rr-plus"></i> {{ translate('add_section') }}
                            </button>
                            <button type="button" id="ts-paste-below" class="tb-icon-btn" title="{{ translate('paste_the_copied_section') }}" aria-label="{{ translate('paste_the_copied_section') }}"><i class="fi fi-rr-clipboard"></i></button>
                            @if ($keepsParts)
                                <button type="button" id="ts-keep-page" class="tb-icon-btn" title="{{ translate('keep_this_page_layout') }}" aria-label="{{ translate('keep_this_page_layout') }}"><i class="fi fi-rr-bookmark"></i></button>
                            @endif
                        </div>
                    @endif
                </aside>

                {{-- CENTER: live storefront --}}
                <main class="tb-canvas">
                    <div class="tb-canvas__inner">
                        @if (!empty($previewUrl))
                            <div class="tb-stage" data-device="desktop">
                                <div class="tb-loader" id="tb-loader"><span class="spinner-border spinner-border-sm"></span> {{ translate('loading_preview') }}</div>
                                <iframe id="tb-frame" class="tb-frame" src="{{ $previewUrl }}" title="{{ translate('storefront_preview') }}"></iframe>
                            </div>
                        @else
                            <div class="tb-empty">{{ translate('storefront_preview_is_unavailable_here') }}</div>
                        @endif
                    </div>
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
                        <button type="button" id="tb-duplicate" class="tb-icon-btn">{{ translate('duplicate') }}</button>
                        <button type="button" id="tb-delete" class="tb-icon-btn tb-icon-btn--danger">{{ translate('delete') }}</button>
                        <button type="button" class="tb-icon-btn" data-move="-1" title="{{ translate('move_up') }}" aria-label="{{ translate('move_up') }}"><i class="fi fi-rr-arrow-small-up"></i></button>
                        <button type="button" class="tb-icon-btn" data-move="1" title="{{ translate('move_down') }}" aria-label="{{ translate('move_down') }}"><i class="fi fi-rr-arrow-small-down"></i></button>
                        <button type="button" id="ts-copy" class="tb-icon-btn" title="{{ translate('copy_section') }}" aria-label="{{ translate('copy_section') }}"><i class="fi fi-rr-copy"></i></button>
                        <button type="button" id="ts-paste" class="tb-icon-btn" title="{{ translate('paste_the_copied_section') }}" aria-label="{{ translate('paste_the_copied_section') }}"><i class="fi fi-rr-clipboard"></i></button>
                        <button type="button" id="ts-keep" class="tb-icon-btn" title="{{ translate('keep_this_section_to_use_again') }}" aria-label="{{ translate('keep_this_section_to_use_again') }}" @disabled(!$keepsParts)><i class="fi fi-rr-bookmark"></i></button>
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
                        <button type="button" class="tb-icon-btn" data-close aria-label="{{ translate('close') }}"><i class="fi fi-rr-cross-small"></i></button>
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
                                                    <span class="tb-chip tb-chip--variant" title="{{ implode(' · ', array_map(fn ($variant) => $studioWords['options'][$variant] ?? $variant, $definition['variants'])) }}">{{ count($definition['variants']) }} {{ translate('styles') }}</span>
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
