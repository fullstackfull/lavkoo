@use('App\Http\Controllers\Admin\Settings\ThemeManagementController')
{{-- The wardrobe: what else this storefront could wear hangs on the rail, and under it the ready-made designs. --}}
@if ($otherThemes->isNotEmpty() || $search)
    <section class="k-wardrobe" id="other-themes" aria-labelledby="k-wardrobe-name">
        <header class="k-wardrobe__head">
            <div>
                <h2 class="k-title" id="k-wardrobe-name">{{ translate('other_themes_of_this_storefront') }}</h2>
                <p>{{ translate('customers_see_one_theme_at_a_time_the_others_wait_here_with_their_versions') }}</p>
            </div>
            <form action="{{ route('admin.theme.index') }}" method="get" role="search">
                <div class="k-search">
                    <x-k.icon name="search" :size="15" />
                    <input type="search" class="k-input" name="searchValue" value="{{ $search }}" placeholder="{{ translate('search') }}" aria-label="{{ translate('search') }}">
                </div>
                <button type="submit" class="visually-hidden">{{ translate('search') }}</button>
            </form>
        </header>
        @if ($otherThemes->isNotEmpty())
            <ul class="k-hangers" tabindex="0" aria-labelledby="k-wardrobe-name">
                @foreach ($otherThemes as $other)
                    @php
                        $versions = $other->versions->sortByDesc('id');
                        $newest = $versions->firstWhere('status', 'draft') ?? $versions->first();
                        $live = $versions->firstWhere('status', 'published');
                        $madeFrom = array_search($other->id, $installedStarters, false);
                    @endphp
                    <li class="k-hanger {{ $live ? 'is-ready' : '' }}" data-other-theme="{{ $other->id }}">
                        <span class="k-hanger__cloth">
                            @if ($madeFrom)
                                <img src="{{ dynamicAsset(path: 'public/assets/lavkoo/starters/' . $madeFrom . '.webp') }}" alt="" width="640" height="480" loading="lazy" decoding="async">
                            @else
                                <b aria-hidden="true" dir="auto">{{ mb_substr($other->name, 0, 1) }}</b>
                            @endif
                        </span>
                        <strong class="k-hanger__name" dir="auto" title="{{ $other->name }}">{{ $other->name }}</strong>
                        <span class="k-hanger__state">{{ $live ? translate('ready_for_customers') : translate('draft_only') }}</span>
                        @if ($other->description)<span class="k-hanger__about" dir="auto" title="{{ $other->description }}">{{ $other->description }}</span>@endif
                        <span class="k-hanger__count">{{ translate('versions') }}: <span class="k-num">{{ $versions->count() }}</span></span>
                        <div class="k-hanger__ways">
                            @if ($live)
                                <form action="{{ route('admin.theme.activate') }}" method="post" onsubmit="return confirm(@js(asked(translate('customers_will_see_this_theme_instead_of_the_one_they_see_now'))))">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $other->id }}">
                                    <button type="submit" class="k-btn k-btn--secondary k-btn--sm">{{ translate('show_it_to_customers') }}</button>
                                </form>
                            @endif
                            @if ($newest)
                                <a href="{{ route('admin.theme.builder.index', ['version' => $newest->id]) }}" class="k-round k-round--small" title="{{ translate('open_in_the_studio') }}" aria-label="{{ translate('open_in_the_studio') }}: {{ $other->name }}"><x-k.icon name="edit" :size="17" /></a>
                                <a href="{{ route('admin.theme.version.export', ['version_id' => ($live ?? $newest)->id]) }}" class="k-round k-round--small" title="{{ translate('export') }}" aria-label="{{ translate('export') }}: {{ $other->name }}"><x-k.icon name="download" :size="17" /></a>
                            @endif
                            @if (!$other->is_system)
                                <form action="{{ route('admin.theme.delete') }}" method="post" onsubmit="return confirm(@js(asked(translate('delete_this_theme_and_all_its_versions'))))">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $other->id }}">
                                    <button type="submit" class="k-round k-round--small k-round--away" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}: {{ $other->name }}"><x-k.icon name="trash" :size="17" /></button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <x-k.empty scene="search_none" :title="translate('no_data_found')" />
        @endif
    </section>
@endif

<section class="k-ready" id="ready-made-themes" aria-labelledby="k-ready-name">
    <header class="k-wardrobe__head">
        <div>
            <h2 class="k-title" id="k-ready-name">{{ translate('ready_made_themes') }}</h2>
            <p>{{ translate('each_one_opens_as_a_new_draft_and_changes_nothing_customers_see') }}</p>
        </div>
        @if (count($installedStarters) < count($starters))
            <form action="{{ route('admin.theme.import-preset') }}" method="post">
                @csrf
                <input type="hidden" name="preset" value="{{ ThemeManagementController::EVERY_STARTER }}">
                <button type="submit" class="k-btn k-btn--secondary k-btn--sm" @disabled($starters === [])>{{ translate('add_all_of_them_as_drafts') }}</button>
            </form>
        @endif
    </header>
    @include('admin-views.theme.partials._ready-made-themes')
</section>
