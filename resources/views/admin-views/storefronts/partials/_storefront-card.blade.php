{{--
    Behind one door: the state it is in, what it still needs before it can sell, who last changed it and why, and the step the state allows. The steps are shown to an admin who holds
    the lifecycle permission; the service refuses what may not be done, and the screen shows its words.
--}}
@use('App\Services\Markets\MarketRegister')
@use('App\Services\Markets\MarketSetup')
@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontLifecycle')
@use('App\Services\Storefront\StorefrontPermissionService')
@use('App\Services\Storefront\StorefrontPreflight')
@php
    $country = $storefront['country'];
    $status = $storefront['status'];
    $state = $status['state'];
    $unmet = $storefront['unmet'];
    $name = StorefrontChoice::nameOf(country: $country);
    $tone = match ($state) {
        StorefrontLifecycle::ACTIVE => 'success',
        StorefrontLifecycle::PAUSED => 'warning',
        StorefrontLifecycle::READY => 'info',
        default => 'neutral',
    };
    // A market that was added from the panel is asked for more than the four every storefront is, and each is listed whether it is met or not.
    $isAskedForMore = MarketRegister::added($country);
    $prerequisites = $isAskedForMore
        ? app(StorefrontPreflight::class)->prerequisites(country: $country)
        : [StorefrontPreflight::LEGAL_TEXTS, StorefrontPreflight::LEGAL_REVIEW, StorefrontPreflight::CURRENCY, StorefrontPreflight::TAX];
    $modesOfThisStorefront = $storefront['is_default'] ? [StorefrontLifecycle::BROWSE_ONLY] : $modes;
    $typed = static fn (string $step, string $field): ?string => old('_step') === $step . '-' . $country ? old($field) : null;
    $wasSent = static fn (string $step): bool => old('_step') === $step . '-' . $country;
    // Asked here rather than passed in, because this partial is rendered on its own as well as from the page, and a permission variable
    // that a caller forgot to pass is a step offered to somebody who may not take it.
    $canMoveTheDefault = StorefrontPermissionService::can(StorefrontPermissionService::DEFAULT_STOREFRONT);
    $stepThatMeets = static fn (string $prerequisite): ?string => MarketRegister::isEnabled()
        ? collect(MarketSetup::STEPS)->search(static fn (array $meets): bool => in_array($prerequisite, $meets, true)) ?: null
        : null;
    $sortedPrerequisites = collect($prerequisites)->sortBy(static fn (string $one): int => (int) !in_array($one, $unmet, true));
@endphp
<article @class(['k-inside', 'is-shown' => $isShown ?? true]) id="storefront-{{ $country }}" data-storefront="{{ $country }}" data-state="{{ $state }}" aria-label="{{ $name }}">
    <header class="k-inside__who">
        <x-k.flag :market="$country" :size="52" />
        <div>
            <h2 dir="auto">{{ $name }}</h2>
            <p><x-k.badge :tone="$tone">{{ translate('storefront_state_' . $state) }}</x-k.badge>@if ($status['mode'])<span>{{ translate('storefront_stop_mode_' . $status['mode']) }}</span>@endif<span class="k-num">{{ $storefront['currency'] }}</span></p>
        </div>
        <nav>
            @if (MarketRegister::isEnabled())
                <x-k.button icon="sliders" :href="route('admin.storefronts.markets.setup', $country)">{{ translate('setup_of_the_market') }}</x-k.button>
            @endif
            @if (!$storefront['is_where_the_platform_started'] && $canOpenTheLegalTexts)
                <x-k.button icon="file-text" :href="route('admin.storefronts.legal-texts.index', $country)">{{ translate('legal_texts') }}</x-k.button>
            @endif
        </nav>
    </header>

    <div class="k-inside__parts">
        <div class="k-inside__known">
            {{-- What the shop does with this state, where the state alone would mislead: a record can say active while nobody can reach the storefront, and one that was never activated can be open to look at. --}}
            @if (!$storefront['is_reachable'])
                <p @class(['k-inside__plain', 'is-bad' => $status['state'] === StorefrontLifecycle::ACTIVE]) data-reachable="no">
                    {{ $status['state'] === StorefrontLifecycle::ACTIVE
                        ? translate('it_is_active_on_record_and_no_visitor_can_reach_it_because_opening_a_storefront_from_this_page_is_switched_off')
                        : translate('no_visitor_can_reach_it_yet') }}
                </p>
            @elseif (in_array($state, [StorefrontLifecycle::DRAFT, StorefrontLifecycle::READY], true))
                <p class="k-inside__plain" data-reachable="yes">{{ translate('visitors_can_look_at_it_and_it_sells_nothing_until_it_is_activated') }}</p>
            @endif
            @if ($storefront['is_default'])
                <p class="k-inside__plain" data-served-first>
                    {{ $storefront['is_where_the_platform_started']
                        ? translate('the_default_storefront_is_active_without_a_record_and_can_only_be_paused_browse_only')
                        : translate('a_visitor_who_has_not_chosen_a_country_is_served_this_storefront_first_and_it_can_only_be_paused_browse_only') }}
                </p>
            @endif
            @if ($status['message'])
                <blockquote class="k-inside__told"><small>{{ translate('what_its_customers_are_told') }}</small><p dir="auto">{{ $status['message'] }}</p>
                    @if ($status['until'])<small>{{ translate('the_stop_is_expected_to_end') }}: {{ dateForItsReaders(date: $status['until'], format: 'j F Y, H:i') }} UTC</small>@endif
                </blockquote>
            @elseif ($status['until'])
                <p class="k-inside__plain">{{ translate('the_stop_is_expected_to_end') }}: {{ dateForItsReaders(date: $status['until'], format: 'j F Y, H:i') }} UTC</p>
            @endif

            <h3 class="k-title">{{ $unmet === [] ? translate('all_that_is_needed_is_there') : translate('still_missing') }}</h3>
            <ul class="k-needs">
                @foreach ($sortedPrerequisites as $prerequisite)
                    @php
                        $isUnmet = in_array($prerequisite, $unmet, true);
                        $step = $isUnmet ? $stepThatMeets($prerequisite) : null;
                    @endphp
                    <li data-prerequisite="{{ $prerequisite }}" data-met="{{ $isUnmet ? 'no' : 'yes' }}">
                        <x-k.icon :name="$isUnmet ? 'close-circle' : 'check-circle'" :size="19" />
                        <span>{{ StorefrontPreflight::label($prerequisite) }}<span class="visually-hidden">: {{ $isUnmet ? translate('unmet') : translate('met') }}</span></span>
                        @if ($step)<a href="{{ route('admin.storefronts.markets.setup', [$country, $step]) }}">{{ translate('go_to_the_step') }}</a>@endif
                    </li>
                @endforeach
                {{-- A prerequisite this list does not know (a later pull request adds one, the selling company) is shown by its own name, so a storefront is never blocked by something the page does not say. --}}
                @foreach (array_diff($unmet, $prerequisites) as $otherPrerequisite)
                    <li data-prerequisite="{{ $otherPrerequisite }}" data-met="no">
                        <x-k.icon name="close-circle" :size="19" /><span>{{ StorefrontPreflight::label($otherPrerequisite) }}<span class="visually-hidden">: {{ translate('unmet') }}</span></span>
                    </li>
                @endforeach
            </ul>

            @if ($status['changed_by'])
                <p class="k-inside__last" data-last-change><x-k.icon name="history" :size="17" />
                    <span><b>{{ translate('last_change') }}</b><span dir="auto">{{ $status['reason'] }}</span><small><bdi>{{ $status['changed_by'] }}</bdi> <span>{{ dateForItsReaders(date: $status['changed_at'], format: 'j F Y, H:i') }}</span> @if ($status['reference'])<span>{{ translate('approval') }}: <bdi>{{ $status['reference'] }}</bdi></span>@endif</small></span>
                </p>
            @endif
        </div>

        @if ($canMoveTheDefault || $canChangeTheLifecycle)
            <div class="k-inside__deeds">
                <h3 class="k-title">{{ translate('what_can_be_done') }}</h3>
                @include('admin-views.storefronts.partials._lifecycle')
                @include('admin-views.storefronts.partials._default')
            </div>
        @endif
    </div>
</article>
