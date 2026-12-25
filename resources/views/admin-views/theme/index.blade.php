@extends('layouts.admin.app')

@section('title', translate('Theme_Management'))

@use('App\Services\Storefront\ProductCountry')
@use('App\Services\Theme\StorefrontThemeResolver')
@use('App\Services\Theme\ThemeCopyToMarket')
@use('App\Services\Theme\ThemePortabilityService')

@section('content')
    @php $storefrontThemes = app(StorefrontThemeResolver::class); @endphp
    <div class="content container-fluid">
        <div class="d-flex justify-content-between align-items-center gap-3 mb-3">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Theme_Management') }}</h2>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.theme.settings.index') }}" class="btn btn-outline-primary">
                    {{ translate('logo_and_icon_of_the_store') }}
                </a>
                <a href="{{ route('admin.theme.builder.index') }}" class="btn btn-primary">
                    {{ translate('Open_Theme_Builder') }}
                </a>
            </div>
        </div>

        @include('admin-views.theme.partials._storefronts-served')

        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">{{ translate('design_file') }}</h5></div>
                    <div class="card-body">
                        <form action="{{ route('admin.theme.import') }}" method="post" enctype="multipart/form-data" class="mb-2">
                            @csrf
                            <div class="form-group">
                                <label class="form-label" for="theme-file">{{ translate('import_a_design_file') }}</label>
                                <input type="file" id="theme-file" name="theme_file" class="form-control" accept="application/json,.json" required>
                                <small class="text-muted">{{ translate('an_imported_file_becomes_a_new_draft_and_what_customers_see_stays_as_it_is_until_you_publish_it') }}</small>
                            </div>
                            <button type="submit" class="btn btn-sm btn-secondary">{{ translate('import') }}</button>
                            <a href="{{ route('admin.theme.example') }}" class="btn btn-sm btn-outline-secondary">
                                <i class="fi fi-rr-download"></i> {{ translate('download_an_example_file') }}
                            </a>
                        </form>
                        <p class="text-muted mb-0 small">
                            {{ translate('publishing_a_draft_keeps_the_version_before_it_so_you_can_always_restore_it') }}
                        </p>
                    </div>
                </div>

                @if($leftBehind->isNotEmpty())
                    <details class="card mt-3" id="themes-left-behind">
                        <summary class="card-header" style="cursor:pointer">
                            {{ translate('old_themes_no_longer_used') }} <span class="badge badge-soft-secondary">{{ $leftBehind->count() }}</span>
                        </summary>
                        <div class="card-body">
                            <p class="text-muted small">{{ translate('customers_see_none_of_these_you_can_save_one_to_a_file_or_delete_it') }}</p>
                            @foreach($leftBehind as $old)
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-top py-2" data-left-behind="{{ $old->id }}">
                                    <span>{{ $old->name }}</span>
                                    <span class="d-flex gap-1">
                                        @if($oldVersion = $old->versions()->latest('id')->first())
                                            <a href="{{ route('admin.theme.version.export', ['version_id' => $oldVersion->id]) }}" class="btn btn-sm btn-outline-secondary">{{ translate('export') }}</a>
                                        @endif
                                        @if(!$old->is_system)
                                            <form action="{{ route('admin.theme.delete') }}" method="post" onsubmit="return confirm('{{ translate('delete_this_theme_and_all_its_versions') }}?')">
                                                @csrf
                                                <input type="hidden" name="id" value="{{ $old->id }}">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('delete') }}</button>
                                            </form>
                                        @endif
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            </div>

            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h5 class="mb-0">{{ translate('design_of_the_store') }}</h5>
                        <form action="{{ route('admin.theme.index') }}" method="get" class="d-flex gap-2">
                            {{-- F-15: which storefront's themes this list is about. Rendered only where there is a choice to make, so a
                                 single-market installation sees the form it always saw. --}}
                            @if (!empty($storefrontChoices))
                                <select name="storefront" class="form-control form-control-sm" onchange="this.form.submit()"
                                    aria-label="{{ translate('storefront') }}">
                                    @foreach ($storefrontChoices as $storefrontCode => $storefrontLabel)
                                        <option value="{{ $storefrontCode }}" @selected($storefrontCode === $selectedStorefront)>
                                            {{ $storefrontLabel }}
                                        </option>
                                    @endforeach
                                </select>
                            @endif
                        </form>
                    </div>
                    <div class="card-body p-0">
                        <div class="k-table-wrap">
                            <table class="k-table">
                                <thead>
                                    <tr>
                                        <th class="w-50">{{ translate('design') }}</th>
                                        <th class="text-center">{{ translate('versions') }}</th>
                                        <th class="text-center">{{ translate('status') }}</th>
                                        <th class="text-center">{{ translate('action') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                @forelse($themes as $theme)
                                    @php
                                        $published = $theme->versions->firstWhere('status', 'published');
                                        $latestDraft = $theme->versions->where('status', 'draft')->sortByDesc('id')->first();
                                        // F-02: with per-channel publishing a theme can have TWO live versions -- the website's and the
                                        // apps' -- so every one of them is listed. `firstWhere` showed one and hid the other, which read
                                        // as "this is what is live" while something else also was. With the switch off there is one, and
                                        // the list is what it always was.
                                        $publishesPerChannel = (bool) config('gcc.theme.publish_per_channel', false);
                                        $liveVersions = $publishesPerChannel
                                            ? $theme->versions->where('status', 'published')->sortBy('published_channel')->values()
                                            : collect(array_filter([$published]));
                                    @endphp
                                    @php $findings = $readiness[$theme->id] ?? ['blocking' => [], 'warnings' => []]; @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-bold" dir="ltr">{{ ThemePortabilityService::THEME_NAME }}</div>
                                            @if($storefrontThemes->keepsThemesByStorefront())
                                                <span class="badge badge-soft-primary" dir="ltr" data-theme-storefront="{{ $storefrontThemes->storefrontOf(theme: $theme) }}">{{ ProductCountry::label(country: $storefrontThemes->storefrontOf(theme: $theme)) }}</span>
                                            @endif

                                            {{-- Said here, where there is width to say it, and before the
                                                 publish button rather than after the live site shows it. --}}
                                            @if($findings['blocking'])
                                                <div class="alert alert-danger py-2 px-3 mt-2 mb-0 small">
                                                    <strong>{{ translate('this_draft_cannot_be_published_yet') }}</strong>
                                                    <ul class="mb-0 ps-3">
                                                        @foreach($findings['blocking'] as $finding)
                                                            <li>
                                                                <strong>{{ translate($finding['label']) }}</strong>
                                                                @if($finding['page'] !== 'home')<span class="text-muted">({{ translate($finding['page']) }})</span>@endif
                                                                — {{ translate($finding['reason_key']) }}. {{ translate($finding['fix_key']) }}.
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endif
                                            @if($findings['warnings'])
                                                <div class="mt-2 small text-muted">
                                                    <strong>{{ translate('publishing_this_draft_as_it_is') }}:</strong>
                                                    <ul class="mb-0 ps-3">
                                                        @foreach($findings['warnings'] as $finding)
                                                            <li>@if($finding['label'] !== 'home'){{ translate($finding['label']) }} — @endif{{ translate($finding['reason_key']) }}.</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="badge badge-soft-info">{{ $theme->versions->count() }}</span>
                                            @foreach($liveVersions as $live)
                                                <span class="badge badge-soft-success">{{ translate('published') }} #{{ $live->id }}@if($publishesPerChannel && $live->published_channel) · {{ translate($live->published_channel === \App\Models\ThemeVersion::CHANNEL_WEB ? 'the_website_only' : 'the_apps_only') }}@endif</span>
                                                @if($live->change_note)
                                                    <div class="small text-muted mt-1">{{ $live->change_note }}</div>
                                                @endif
                                            @endforeach
                                            @if($latestDraft)
                                                <span class="badge badge-soft-warning">{{ translate('draft') }} #{{ $latestDraft->id }}</span>
                                                @if($latestDraft->isScheduled())
                                                    {{-- F-08: on the clock of the theme's own market, with the zone beside it, because a
                                                         time with no zone can be read as the wrong one. The stored moment is absolute and
                                                         in the platform's zone; this is the operator's wall clock. --}}
                                                    @php $clock = app(\App\Services\Theme\ThemeScheduleClock::class); @endphp
                                                    <span class="badge badge-soft-info" dir="auto">
                                                        {{ translate('publishes') }}
                                                        {{ $clock->onTheMarketsClock($theme, $latestDraft->publish_at)?->toDayDateTimeString() }}
                                                        ({{ $clock->labelOf($theme) }})
                                                        @if($publishesPerChannel && $latestDraft->scheduled_channel)
                                                            · {{ $latestDraft->scheduled_channel === \App\Models\ThemeVersion::CHANNEL_WEB ? translate('the_website_only') : translate('the_apps_only') }}
                                                        @endif
                                                    </span>
                                                @endif
                                                @php $report = $compatibility[$theme->id] ?? null; @endphp
                                                @if($report && $report['sections'] > 0)
                                                    <span class="badge {{ empty($report['withheld']) ? 'badge-soft-success' : 'badge-soft-danger' }}"
                                                          title="{{ empty($report['withheld'])
                                                              ? translate('every_section_of_this_draft_renders_in_the_mobile_app')
                                                              : translate('sections_the_app_cannot_show') . ': ' . collect($report['withheld'])->map(fn ($gap) => translate($gap['label']) . ($gap['count'] > 1 ? ' ×' . $gap['count'] : ''))->implode(', ') }}">
                                                        {{ translate('App') }} {{ $report['app_supported'] }}/{{ $report['sections'] }}
                                                    </span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if($theme->is_active && $liveVersions->isNotEmpty())
                                                <span class="badge badge-soft-success">{{ translate('visible_to_customers_now') }}</span>
                                            @else
                                                <span class="badge badge-soft-secondary">{{ translate('not_published_yet') }}</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex flex-wrap gap-1 justify-content-center">
                                                @if($latestDraft)
                                                    @php $report = $compatibility[$theme->id] ?? null; @endphp
                                                    @if($findings['blocking'])
                                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled
                                                                title="{{ translate('fix_the_sections_listed_beside_this_theme_first') }}">
                                                            {{ translate('publish_draft') }}
                                                        </button>
                                                    @else
                                                        <form action="{{ route('admin.theme.version.publish') }}" method="post"
                                                              class="d-flex flex-column gap-1"
                                                              onsubmit="return confirm('{{ !empty($report['withheld'])
                                                                  ? translate('publish_this_draft') . '? ' . count($report['withheld']) . ' ' . translate('section_types_will_not_appear_in_the_mobile_app')
                                                                  : translate('publish_this_draft') . '?' }}')">
                                                            @csrf
                                                            <input type="hidden" name="version_id" value="{{ $latestDraft->id }}">
                                                            {{-- The sentence that makes a rollback three months from now a choice
                                                                 rather than a guess between two version numbers. --}}
                                                            <input type="text" name="change_note" maxlength="300"
                                                                   class="form-control form-control-sm"
                                                                   placeholder="{{ translate('what_changed_optional') }}">
                                                            {{-- F-02: a shop puts a redesign on its website first and lets its apps take
                                                                 it when their release goes out, so a publish says which surface it is
                                                                 for. Offered only while `gcc.theme.publish_per_channel` is on; with it
                                                                 off this form is the one it always was and a publish is for both. --}}
                                                            @include('admin-views.theme.partials._publish-channel', ['fieldClass' => 'form-control form-control-sm'])
                                                            <button type="submit" class="btn btn-sm btn-outline-success">{{ translate('publish_draft') }}</button>
                                                        </form>

                                                        {{-- Or at a chosen hour, with nobody at a keyboard for it. The same
                                                             check runs again when it fires: hours pass, and a section that
                                                             was fine when the time was set can be broken by the time it
                                                             arrives. --}}
                                                        @if($latestDraft->isScheduled())
                                                            <form action="{{ route('admin.theme.version.schedule') }}" method="post">
                                                                @csrf
                                                                <input type="hidden" name="version_id" value="{{ $latestDraft->id }}">
                                                                <input type="hidden" name="cancel" value="1">
                                                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ translate('cancel_scheduled_publish') }}</button>
                                                            </form>
                                                        @elseif($schedulerOk)
                                                            <form action="{{ route('admin.theme.version.schedule') }}" method="post"
                                                                  class="d-flex flex-column gap-1">
                                                                @csrf
                                                                <input type="hidden" name="version_id" value="{{ $latestDraft->id }}">
                                                                <input type="datetime-local" name="publish_at" class="form-control form-control-sm">
                                                                @include('admin-views.theme.partials._publish-channel', ['fieldClass' => 'form-control form-control-sm'])
                                                                <small class="text-muted">{{ app(\App\Services\Theme\ThemeScheduleClock::class)->labelOf($theme) }}</small>
                                                                <button type="submit" class="btn btn-sm btn-outline-info">{{ translate('publish_later') }}</button>
                                                            </form>
                                                        @else
                                                            <small class="text-muted d-block" style="max-width:12rem">
                                                                {{ translate('scheduled_publishing_needs_the_server_cron_to_be_running') }}
                                                            </small>
                                                        @endif
                                                    @endif
                                                @endif
                                                @php $exportable = $published ?? $latestDraft; @endphp
                                                @if($exportable)
                                                    <a href="{{ route('admin.theme.version.export', ['version_id' => $exportable->id]) }}"
                                                       class="btn btn-sm btn-outline-secondary">{{ translate('export') }}</a>
                                                    {{-- F-11: this market's theme becomes another market's draft, with its own section
                                                         identities, banner rows and asset files. Offered only once themes belong to
                                                         storefronts, and never for the market the theme already belongs to. --}}
                                                    @php $copyMarkets = app(ThemeCopyToMarket::class)->marketsFor($exportable); @endphp
                                                    @if(count($copyMarkets) > 0)
                                                        <form action="{{ route('admin.theme.copy-to-market') }}" method="post" class="d-flex gap-1">
                                                            @csrf
                                                            <input type="hidden" name="version_id" value="{{ $exportable->id }}">
                                                            <select name="market" class="form-control form-control-sm" style="max-width:7rem" required>
                                                                <option value="">{{ translate('market') }}</option>
                                                                @foreach($copyMarkets as $copyMarket)
                                                                    <option value="{{ $copyMarket }}">{{ ProductCountry::label(country: $copyMarket) }}</option>
                                                                @endforeach
                                                            </select>
                                                            <button type="submit" class="btn btn-sm btn-outline-primary"
                                                                    title="{{ translate('the_copy_is_a_draft_of_that_market_and_changes_nothing_it_serves_today') }}">
                                                                {{ translate('copy_to_market') }}
                                                            </button>
                                                        </form>
                                                    @endif
                                                @endif
                                                @foreach($theme->versions->where('status', 'archived')->sortByDesc('id')->take(3) as $archived)
                                                    <form action="{{ route('admin.theme.version.restore') }}" method="post"
                                                          onsubmit="return confirm('{{ translate('restore_this_version_into_a_new_draft') }}?')">
                                                        @csrf
                                                        <input type="hidden" name="version_id" value="{{ $archived->id }}">
                                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                                                title="{{ $archived->change_note ?: ($archived->published_at?->toDayDateTimeString() ?? translate('never_published')) }}">
                                                            {{ translate('restore') }} #{{ $archived->id }}
                                                        </button>
                                                    </form>
                                                @endforeach
                                                @if($published)
                                                    <form action="{{ route('admin.theme.version.duplicate') }}" method="post">
                                                        @csrf
                                                        <input type="hidden" name="version_id" value="{{ $published->id }}">
                                                        <button type="submit" class="btn btn-sm btn-outline-secondary">{{ translate('duplicate_to_draft') }}</button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>

                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center py-4">
                                            <p class="text-muted">{{ translate('this_storefront_has_no_design_of_its_own_yet') }}</p>
                                            <form action="{{ route('admin.theme.store') }}" method="post">
                                                @csrf
                                                <button type="submit" class="btn btn-primary">{{ translate('start_the_design_of_this_storefront') }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Theme images.
                 Deliberately OUTSIDE the themes table: .table-responsive is a scroll container with a
                 constrained height, so an expanding panel inside a cell spilled past the card edge
                 (measured at 704px of table inside a 640px box). Its own card has no such constraint.

                 <details> rather than a Bootstrap collapse, because this admin serves Bootstrap 4.5
                 while other areas serve 5.x and the data-toggle/data-bs-toggle attribute differs
                 between them. <details> needs no JS at all. --}}
            @if($assetsReady)
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">{{ translate('Theme_Images') }}</h5>
                            <small class="text-muted">
                                {{ translate('upload_logos_favicons_and_backgrounds_then_paste_the_url_into_a_theme_setting') }}
                            </small>
                        </div>
                        <div class="card-body">
                            @forelse($themes as $theme)
                                <details class="v2-theme-assets mb-2 border rounded p-2" @if($loop->first) open @endif>
                                    <summary class="text-primary" style="cursor:pointer;">
                                        {{ ThemePortabilityService::THEME_NAME }}
                                        <span class="badge badge-soft-info">{{ $theme->assets->count() }}</span>
                                        @if($theme->is_active)
                                            <span class="badge badge-soft-success">{{ translate('active') }}</span>
                                        @endif
                                    </summary>

                                    <div class="pt-3">
                                        {{-- `row`, not BS4's `form-row`: this layout loads Bootstrap 5.3, where
                                             form-row and btn-block were removed and silently do nothing. --}}
                                        <form action="{{ route('admin.theme.asset.upload') }}" method="post"
                                              enctype="multipart/form-data" class="row align-items-end mb-3">
                                            @csrf
                                            <input type="hidden" name="theme_id" value="{{ $theme->id }}">
                                            <div class="col-md-5 mb-2">
                                                <label class="form-label mb-1" for="asset-file-{{ $theme->id }}">{{ translate('image') }}</label>
                                                <input type="file" id="asset-file-{{ $theme->id }}" name="asset" class="form-control" required
                                                       accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml,image/x-icon">
                                            </div>
                                            <div class="col-md-4 mb-2">
                                                <label class="form-label mb-1" for="asset-label-{{ $theme->id }}">{{ translate('label') }}</label>
                                                <input type="text" id="asset-label-{{ $theme->id }}" name="label" class="form-control" maxlength="120"
                                                       placeholder="{{ translate('for_example_header_logo') }}">
                                            </div>
                                            <div class="col-md-3 mb-2">
                                                <button type="submit" class="btn btn-primary w-100">{{ translate('upload') }}</button>
                                            </div>
                                            <div class="col-12">
                                                <small class="text-muted">
                                                    {{ translate('images_only_up_to') }}
                                                    {{ round($maxAssetSize / 1024 / 1024) }}MB.
                                                    {{ translate('the_file_type_is_verified_from_the_file_contents_not_its_name') }}
                                                </small>
                                            </div>
                                        </form>

                                        <div class="row">
                                            @forelse($theme->assets->sortByDesc('id') as $asset)
                                                <div class="col-xl-6 mb-2">
                                                    <div class="d-flex align-items-center gap-2 border rounded p-2 h-100">
                                                        <img src="{{ $asset->url }}" alt="{{ $asset->label ?? translate('theme_image') }}"
                                                             style="width:48px;height:48px;object-fit:contain;flex:0 0 auto;">
                                                        <div class="flex-grow-1 min-w-0">
                                                            <div class="fw-bold text-truncate">{{ $asset->label ?? translate('untitled') }}</div>
                                                            <input type="text" dir="ltr" readonly class="form-control form-control-sm"
                                                                   onfocus="this.select();" value="{{ $asset->url }}"
                                                                   title="{{ translate('copy_this_url_into_a_theme_setting') }}">
                                                            <small class="text-muted">
                                                                {{ $asset->mime_type }} · {{ $asset->size_for_humans }}
                                                            </small>
                                                        </div>
                                                        <form action="{{ route('admin.theme.asset.delete') }}" method="post"
                                                              onsubmit="return confirm('{{ translate('delete_this_image') }}?')">
                                                            @csrf
                                                            <input type="hidden" name="id" value="{{ $asset->id }}">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('delete') }}</button>
                                                        </form>
                                                    </div>
                                                </div>
                                            @empty
                                                <div class="col-12">
                                                    <p class="text-muted mb-0 small">{{ translate('no_images_uploaded_for_this_theme_yet') }}</p>
                                                </div>
                                            @endforelse
                                        </div>
                                    </div>
                                </details>
                            @empty
                                <p class="text-muted mb-0">{{ translate('create_a_theme_first_then_upload_its_images_here') }}</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
