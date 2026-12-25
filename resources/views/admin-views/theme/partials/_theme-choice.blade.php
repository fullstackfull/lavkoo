@use('App\Services\Theme\Experience\ExperienceContract')
@use('App\Services\Theme\Experience\ExperiencePresets')
@use('App\Services\Theme\Starters\StarterContent')
@use('App\Services\Theme\Studio\ThemeStudioWords')
@php
    $starterWords = ThemeStudioWords::describing($starters);
    $wordsOfStarters = StarterContent::isArabic(getDefaultLanguage()) ? 'ar' : 'en';
@endphp
@if($otherThemes->isNotEmpty())
    <div class="card mb-3" id="other-themes">
        <div class="card-header">
            <h5 class="mb-0">{{ translate('other_themes_of_this_storefront') }}</h5>
            <small class="text-muted">{{ translate('customers_see_one_theme_at_a_time_the_others_wait_here_with_their_versions') }}</small>
        </div>
        <div class="card-body py-0">
            @foreach($otherThemes as $other)
                @php
                    $versions = $other->versions->sortByDesc('id');
                    $newest = $versions->firstWhere('status', 'draft') ?? $versions->first();
                    $live = $versions->firstWhere('status', 'published');
                @endphp
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 @if(!$loop->first) border-top @endif" data-other-theme="{{ $other->id }}">
                    <div>
                        <strong dir="auto">{{ $other->name }}</strong>
                        <span class="badge badge-soft-info">{{ $versions->count() }} {{ translate('versions') }}</span>
                        <span class="badge {{ $live ? 'badge-soft-success' : 'badge-soft-warning' }}">{{ $live ? translate('ready_for_customers') : translate('draft_only') }}</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if($newest)
                            <a href="{{ route('admin.theme.builder.index', ['version' => $newest->id]) }}" class="btn btn-sm btn-outline-primary">{{ translate('open_in_the_studio') }}</a>
                            <a href="{{ route('admin.theme.version.export', ['version_id' => ($live ?? $newest)->id]) }}" class="btn btn-sm btn-outline-secondary">{{ translate('export') }}</a>
                        @endif
                        @if($live)
                            <form action="{{ route('admin.theme.activate') }}" method="post" onsubmit="return confirm(@js(translate('customers_will_see_this_theme_instead_of_the_one_they_see_now') . '?'))">
                                @csrf
                                <input type="hidden" name="id" value="{{ $other->id }}">
                                <button type="submit" class="btn btn-sm btn-success">{{ translate('show_it_to_customers') }}</button>
                            </form>
                        @endif
                        @if(!$other->is_system)
                            <form action="{{ route('admin.theme.delete') }}" method="post" onsubmit="return confirm(@js(translate('delete_this_theme_and_all_its_versions') . '?'))">
                                @csrf
                                <input type="hidden" name="id" value="{{ $other->id }}">
                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('delete') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif

<div class="card" id="ready-made-themes">
    <div class="card-header">
        <h5 class="mb-0">{{ translate('ready_made_themes') }}</h5>
        <small class="text-muted">{{ translate('each_one_opens_as_a_new_draft_and_changes_nothing_customers_see') }}</small>
    </div>
    <div class="card-body">
        <div class="row g-3">
            @foreach($starters as $starter => $about)
                @php
                    $look = array_replace_recursive(ExperienceContract::defaults(), ExperiencePresets::valuesOf($starter));
                    $colors = $look[$look['appearance']['color_mode'] === 'dark' ? 'dark' : 'light'];
                @endphp
                <div class="col-sm-6 col-xl-4">
                    <div class="border rounded h-100 d-flex flex-column overflow-hidden" data-starter="{{ $starter }}">
                        <div aria-hidden="true" style="height:104px;padding:14px;background:linear-gradient(140deg,{{ $colors['background'] }},{{ $colors['surface_alt'] }})">
                            <div style="height:100%;border:1px solid {{ $colors['border'] }};background:{{ $colors['surface'] }};border-radius:{{ min(20, $look['shape']['radius_card']) }}px;display:flex;gap:8px;align-items:flex-end;padding:10px">
                                @foreach(['primary', 'accent', 'highlight'] as $role)
                                    <span style="width:30px;height:12px;border-radius:{{ min(8, $look['shape']['radius_button']) }}px;background:{{ $colors[$role] }}"></span>
                                @endforeach
                            </div>
                        </div>
                        <div class="p-3 d-flex flex-column gap-2 flex-grow-1">
                            <strong dir="ltr" class="text-start">{{ $about['name'] }}</strong>
                            <span class="text-muted small flex-grow-1">{{ $starterWords[$about['hint']] }}</span>
                            <span class="text-muted small">{{ translate('Home') }}@foreach($about['pages'] as $title)، {{ $title[$wordsOfStarters] }}@endforeach</span>
                            <form action="{{ route('admin.theme.import-preset') }}" method="post">
                                @csrf
                                <input type="hidden" name="preset" value="{{ $starter }}">
                                <button type="submit" class="btn btn-sm btn-outline-primary">
                                    {{ isset($installedStarters[$starter]) ? translate('open_the_one_you_have') : translate('start_from_this_theme') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <form action="{{ route('admin.theme.import-preset') }}" method="post" class="mt-3">
            @csrf
            <input type="hidden" name="preset" value="{{ \App\Http\Controllers\Admin\Settings\ThemeManagementController::EVERY_STARTER }}">
            <button type="submit" class="btn btn-sm btn-outline-secondary" @disabled(count($installedStarters) === count($starters))>{{ translate('add_all_of_them_as_drafts') }}</button>
        </form>
        <form action="{{ route('admin.theme.store') }}" method="post" class="d-flex flex-wrap align-items-end gap-2 mt-4">
            @csrf
            <div>
                <label class="form-label mb-1" for="new-theme-name">{{ translate('name_of_a_new_theme') }}</label>
                <input type="text" id="new-theme-name" name="name" maxlength="191" required class="form-control form-control-sm" value="{{ old('name') }}">
            </div>
            <div>
                <label class="form-label mb-1" for="new-theme-starter">{{ translate('start_from') }}</label>
                <select id="new-theme-starter" name="starter" class="form-control form-control-sm">
                    <option value="">{{ translate('an_empty_page') }}</option>
                    @foreach($starters as $starter => $about)
                        <option value="{{ $starter }}">{{ $about['name'] }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-sm btn-primary">{{ translate('create_theme') }}</button>
        </form>
    </div>
</div>
