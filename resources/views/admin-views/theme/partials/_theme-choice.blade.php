@if($otherThemes->isNotEmpty() || $search)
    <div class="card mb-3" id="other-themes">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h5 class="mb-0">{{ translate('other_themes_of_this_storefront') }}</h5>
                <small class="text-muted">{{ translate('customers_see_one_theme_at_a_time_the_others_wait_here_with_their_versions') }}</small>
            </div>
            <form action="{{ route('admin.theme.index') }}" method="get" class="d-flex gap-2" role="search">
                <input type="search" name="searchValue" class="form-control form-control-sm" value="{{ $search }}" placeholder="{{ translate('search') }}" aria-label="{{ translate('search') }}">
                <button type="submit" class="btn btn-sm btn-primary">{{ translate('search') }}</button>
            </form>
        </div>
        <div class="card-body py-0">
            @forelse($otherThemes as $other)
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
                        @if($other->description)<div class="small text-muted" dir="auto">{{ $other->description }}</div>@endif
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
            @empty
                <p class="text-muted py-3 mb-0">{{ translate('no_Data_Found') }}</p>
            @endforelse
        </div>
    </div>
@endif

<div class="card" id="ready-made-themes">
    <div class="card-header">
        <h5 class="mb-0">{{ translate('ready_made_themes') }}</h5>
        <small class="text-muted">{{ translate('each_one_opens_as_a_new_draft_and_changes_nothing_customers_see') }}</small>
    </div>
    <div class="card-body">
        @include('admin-views.theme.partials._ready-made-themes')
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
            <div>
                <label class="form-label mb-1" for="new-theme-description">{{ translate('description') }}</label>
                <input type="text" id="new-theme-description" name="description" maxlength="500" class="form-control form-control-sm" value="{{ old('description') }}">
            </div>
            @include('admin-views.theme.partials._storefront-field')
            <button type="submit" class="btn btn-sm btn-primary">{{ translate('create_theme') }}</button>
        </form>
    </div>
</div>
