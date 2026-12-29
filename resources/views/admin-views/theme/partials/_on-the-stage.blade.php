@use('App\Models\ThemeVersion')
@use('App\Services\Storefront\ProductCountry')
@use('App\Services\Storefront\StorefrontChoice')
@php
    $shown = $frames ?? [];
    $first = array_key_first($shown);
    $archivedVersions = $theme->versions->where('status', 'archived')->sortByDesc('id')->take(3)->sortBy('id');
@endphp
{{-- The shop itself, in what it wears: at the start its name and its versions on their chain, at the end the shop on a computer and on a phone. --}}
<section class="k-pane k-night k-stage k-atelier" data-k-atelier aria-label="{{ $theme->name }}">
    <div class="k-atelier__said">
        <p class="k-atelier__state {{ $theme->is_active && $published ? 'is-worn' : '' }}"><i aria-hidden="true"></i>
            @if (!$published){{ translate('not_published_yet') }}@elseif ($theme->is_active){{ translate('visible_to_customers_now') }}@else{{ translate('ready_for_customers') }}@endif
        </p>
        <h2 class="k-atelier__name"><bdi>{{ $theme->name }}</bdi></h2>
        @if ($theme->description)<p class="k-atelier__about" dir="auto">{{ $theme->description }}</p>@endif
        @if ($storefrontThemes->keepsThemesByStorefront())
            <p class="k-atelier__market"><x-k.flag :market="$storefrontThemes->storefrontOf(theme: $theme)" :size="20" /><span data-theme-storefront="{{ $storefrontThemes->storefrontOf(theme: $theme) }}" title="{{ ProductCountry::label(country: $storefrontThemes->storefrontOf(theme: $theme)) }}">{{ StorefrontChoice::nameOf(country: $storefrontThemes->storefrontOf(theme: $theme)) }}</span></p>
        @endif

        <ol class="k-chain" aria-label="{{ translate('versions') }}">
            @foreach ($archivedVersions as $archived)
                <li class="k-chain__link">
                    <span class="k-chain__name">{{ translate('version') }} <span class="k-num">{{ $archived->id }}</span></span>
                    <span class="k-chain__note" dir="auto">{{ $archived->change_note ?: ($archived->published_at ? dateForItsReaders(date: $archived->published_at, format: 'j M Y') : translate('never_published')) }}</span>
                    <form action="{{ route('admin.theme.version.restore') }}" method="post"
                          onsubmit="return confirm('{{ asked(translate('restore_this_version_into_a_new_draft')) }}')">
                        @csrf
                        <input type="hidden" name="version_id" value="{{ $archived->id }}">
                        <button type="submit" class="k-chain__do"
                                title="{{ $archived->change_note ?: ($archived->published_at ? dateForItsReaders(date: $archived->published_at, format: 'j M Y, H:i') : translate('never_published')) }}"><x-k.icon name="history" :size="15" /> {{ translate('restore') }}<span class="visually-hidden"> #{{ $archived->id }}</span></button>
                    </form>
                </li>
            @endforeach
            @if ($published)
            @foreach ($liveVersions as $live)
                <li class="k-chain__link is-live">
                    <span class="k-chain__name">{{ translate('published') }} #{{ $live->id }}</span>
                    @if ($publishesPerChannel && $live->published_channel)
                        <span class="k-chain__note">{{ translate($live->published_channel === ThemeVersion::CHANNEL_WEB ? 'the_website_only' : 'the_apps_only') }}</span>
                    @endif
                    @if ($live->change_note)<span class="k-chain__note" dir="auto">{{ $live->change_note }}</span>@endif
                    @if ($live->id === $published->id)
                        <form action="{{ route('admin.theme.version.duplicate') }}" method="post">
                            @csrf
                            <input type="hidden" name="version_id" value="{{ $published->id }}">
                            <button type="submit" class="k-chain__do"><x-k.icon name="copy" :size="15" /> {{ translate('duplicate_to_draft') }}</button>
                        </form>
                    @endif
                </li>
            @endforeach
            @endif
            @if ($latestDraft)
                <li class="k-chain__link is-draft">
                    <span class="k-chain__name">{{ translate('draft') }} #{{ $latestDraft->id }}</span>
                    @if ($latestDraft->isScheduled())
                        {{-- F-08: on the clock of the theme's own market, with the zone beside it, because a time with no zone can be read as the wrong one. The stored moment is
                             absolute and in the platform's zone; this is the operator's wall clock. --}}
                        <span class="k-chain__note" dir="auto">
                            {{ translate('publishes') }}
                            {{ dateForItsReaders(date: $clock->onTheMarketsClock($theme, $latestDraft->publish_at), format: 'l j M Y, H:i') }}
                            ({{ $clock->labelOf($theme) }})
                        </span>
                        @if ($publishesPerChannel && $latestDraft->scheduled_channel)
                            <span class="k-chain__note">{{ $latestDraft->scheduled_channel === ThemeVersion::CHANNEL_WEB ? translate('the_website_only') : translate('the_apps_only') }}</span>
                        @endif
                    @endif
                    <a class="k-chain__do" href="{{ route('admin.theme.builder.index', ['version' => $latestDraft->id]) }}"><x-k.icon name="edit" :size="15" /> {{ translate('open_in_the_studio') }}</a>
                </li>
            @endif
        </ol>
        <p class="k-atelier__count">{{ translate('versions') }}: <span class="k-num">{{ $theme->versions->count() }}</span></p>
    </div>

    <div class="k-atelier__shop">
        @if ($shown)
            @if (count($shown) > 1)
                <div class="k-segments k-atelier__choice" data-k-segments role="group" aria-label="{{ translate('which_version_is_shown') }}">
                    @foreach ($shown as $state => $frame)
                        <button type="button" aria-pressed="{{ $state === $first ? 'true' : 'false' }}" data-k-shop-web="{{ $frame['web'] }}" data-k-shop-app="{{ $frame['app'] }}">{{ translate($state === 'live' ? 'what_customers_see_today' : 'the_draft_that_waits') }}</button>
                    @endforeach
                </div>
            @endif
            <div class="k-atelier__screens">
                <div class="k-window k-atelier__computer">
                    <div class="k-window__bar"><svg viewBox="0 0 24 12" aria-hidden="true"><circle cx="4" cy="6" r="3" fill="currentColor"/><circle cx="12" cy="6" r="3" fill="currentColor" opacity=".6"/><circle cx="20" cy="6" r="3" fill="currentColor" opacity=".35"/></svg><span class="k-window__address">{{ parse_url(route('home'), PHP_URL_HOST) }}</span><a href="{{ $shown[$first]['web'] }}" target="_blank" rel="noopener" data-k-shop-open title="{{ translate('open_it_in_a_new_window') }}" aria-label="{{ translate('open_it_in_a_new_window') }}"><x-k.icon name="arrow-out" :size="15" /></a></div>
                    <div class="k-shopframe is-coming" data-k-shopframe="web" style="--k-wide: 1280"><x-k.waiting :label="translate('the_shop_is_opening')" /><iframe data-src="{{ $shown[$first]['web'] }}" tabindex="-1" title="{{ translate('the_shop_on_a_computer') }}"></iframe></div>
                </div>
                <div class="k-phone k-atelier__phone">
                    <div class="k-phone__screen"><div class="k-shopframe is-coming" data-k-shopframe="app" style="--k-wide: 390"><x-k.waiting :label="translate('the_shop_is_opening')" /><iframe data-src="{{ $shown[$first]['app'] }}" tabindex="-1" title="{{ translate('the_shop_on_a_phone') }}"></iframe></div></div>
                </div>
            </div>
        @else
            <x-k.empty scene="door" :title="translate('not_published_yet')" />
        @endif
    </div>

    @if ($exportable)
        <footer class="k-atelier__foot">
            <a href="{{ route('admin.theme.version.export', ['version_id' => $exportable->id]) }}" class="k-btn k-btn--secondary k-btn--sm"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
            {{-- F-11: this market's theme becomes another market's draft, with its own section identities, banner rows and asset files. Offered only once themes belong to
                 storefronts, and never for the market the theme already belongs to. --}}
            @php $copyMarkets = app(\App\Services\Theme\ThemeCopyToMarket::class)->marketsFor($exportable); @endphp
            @if (count($copyMarkets) > 0)
                <form action="{{ route('admin.theme.copy-to-market') }}" method="post" class="k-joined k-atelier__copy">
                    @csrf
                    <input type="hidden" name="version_id" value="{{ $exportable->id }}">
                    <select name="market" class="k-select" aria-label="{{ translate('copy_to_market') }}" required>
                        <option value="">{{ translate('market') }}</option>
                        @foreach ($copyMarkets as $copyMarket)
                            <option value="{{ $copyMarket }}">{{ ProductCountry::label(country: $copyMarket) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="k-btn k-btn--secondary k-btn--sm"
                            title="{{ translate('the_copy_is_a_draft_of_that_market_and_changes_nothing_it_serves_today') }}"><x-k.icon name="copy" :size="15" /> {{ translate('copy_to_market') }}</button>
                </form>
            @endif
        </footer>
    @endif
</section>
