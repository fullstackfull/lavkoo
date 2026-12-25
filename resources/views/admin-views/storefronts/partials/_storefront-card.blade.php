{{--
    One storefront: the state it is in, what it still needs before it can sell, who last changed it and why, and the step the state allows. The steps are shown to an admin who holds
    the lifecycle permission; the service refuses what may not be done, and the screen shows its words.
--}}
@use('App\Services\Markets\MarketRegister')
@use('App\Services\Storefront\StorefrontCountry')
@use('App\Services\Storefront\StorefrontLifecycle')
@use('App\Services\Storefront\StorefrontPermissionService')
@use('App\Services\Storefront\StorefrontPreflight')
@php
    $country = $storefront['country'];
    $status = $storefront['status'];
    $state = $status['state'];
    $unmet = $storefront['unmet'];
    $tone = match ($state) {
        StorefrontLifecycle::ACTIVE => 'success',
        StorefrontLifecycle::PAUSED => 'warning',
        StorefrontLifecycle::READY => 'info',
        default => 'neutral',
    };
    // A market that was added from the panel is asked for more than the four every storefront is, and each is listed whether it is met or not.
    $isAskedForMore = MarketRegister::added(StorefrontCountry::of($country));
    $prerequisites = array_intersect_key(StorefrontPreflight::LABELS, array_flip($isAskedForMore
        ? app(StorefrontPreflight::class)->prerequisites(country: $country)
        : [StorefrontPreflight::LEGAL_TEXTS, StorefrontPreflight::LEGAL_REVIEW, StorefrontPreflight::CURRENCY, StorefrontPreflight::TAX]));
    $modesOfThisStorefront = $storefront['is_default'] ? [StorefrontLifecycle::BROWSE_ONLY] : $modes;
    $typed = static fn (string $step, string $field): ?string => old('_step') === $step . '-' . $country ? old($field) : null;
    // Asked here rather than passed in, because this partial is rendered on its own as well as from the page, and a permission variable
    // that a caller forgot to pass is a step offered to somebody who may not take it.
    $canMoveTheDefault = StorefrontPermissionService::can(StorefrontPermissionService::DEFAULT_STOREFRONT);
@endphp
<x-k.card :title="$country . ' · ' . $storefront['currency']" id="storefront-{{ $country }}" data-storefront="{{ $country }}" data-state="{{ $state }}">
    <x-slot:actions>
        <x-k.badge :tone="$tone">{{ translate('storefront_state_' . $state) }}@if ($status['mode']) · {{ translate('storefront_stop_mode_' . $status['mode']) }}@endif</x-k.badge>
    </x-slot:actions>

    {{-- What the shop does with this state, where the state alone would mislead: a record can say active while nobody can reach the storefront, and one that was never activated can be open to look at. --}}
    @if (!$storefront['is_reachable'])
        <p class="fs-12 {{ $status['state'] === StorefrontLifecycle::ACTIVE ? 'text-danger' : 'text-muted' }}" data-reachable="no">
            {{ $status['state'] === StorefrontLifecycle::ACTIVE
                ? translate('it_is_active_on_record_and_no_visitor_can_reach_it_because_opening_a_storefront_from_this_page_is_switched_off')
                : translate('no_visitor_can_reach_it_yet') }}
        </p>
    @elseif (in_array($state, [StorefrontLifecycle::DRAFT, StorefrontLifecycle::READY], true))
        <p class="fs-12 text-muted" data-reachable="yes">{{ translate('visitors_can_look_at_it_and_it_sells_nothing_until_it_is_activated') }}</p>
    @endif

    @if ($storefront['is_default'])
        <p class="fs-12 text-muted" data-served-first>
            {{ $storefront['is_where_the_platform_started']
                ? translate('the_default_storefront_is_active_without_a_record_and_can_only_be_paused_browse_only')
                : translate('a_visitor_who_has_not_chosen_a_country_is_served_this_storefront_first_and_it_can_only_be_paused_browse_only') }}
        </p>
    @endif

    <ul class="list-unstyled fs-12 mb-3">
        @foreach ($prerequisites as $prerequisite => $label)
            @php $isUnmet = in_array($prerequisite, $unmet, true); @endphp
            <li class="mb-1" data-prerequisite="{{ $prerequisite }}" data-met="{{ $isUnmet ? 'no' : 'yes' }}">
                <x-k.badge :tone="$isUnmet ? 'danger' : 'success'" :dot="false">{{ $isUnmet ? translate('unmet') : translate('met') }}</x-k.badge>
                {{ translate($label) }}
            </li>
        @endforeach
        {{-- A prerequisite this list does not know (a later pull request adds one, the selling company) is shown by its own name, so a storefront is never blocked by something the page does not say. --}}
        @foreach (array_diff($unmet, array_keys($prerequisites)) as $otherPrerequisite)
            <li class="mb-1" data-prerequisite="{{ $otherPrerequisite }}" data-met="no">
                <x-k.badge tone="danger" :dot="false">{{ translate('unmet') }}</x-k.badge>
                <code>{{ $otherPrerequisite }}</code>
            </li>
        @endforeach
    </ul>

    @if (MarketRegister::isEnabled())
        <a class="btn btn-outline-secondary btn-sm mb-3" href="{{ route('admin.storefronts.markets.setup', $country) }}">{{ translate('setup_of_the_market') }}</a>
    @endif
    @if (!$storefront['is_where_the_platform_started'] && $canOpenTheLegalTexts)
        <a class="btn btn-outline-secondary btn-sm mb-3" href="{{ route('admin.storefronts.legal-texts.index', $country) }}">{{ translate('legal_texts') }}</a>
    @endif

    @if ($status['changed_by'])
        <p class="fs-12 text-muted mb-1" data-last-change>
            {{ translate('last_change') }}: {{ $status['changed_by'] }}, {{ $status['changed_at'] }}: {{ $status['reason'] }}@if ($status['reference']) ({{ translate('approval') }}: {{ $status['reference'] }})@endif
        </p>
    @endif
    @if ($status['message'])
        <p class="fs-12 mb-1">{{ translate('what_its_customers_are_told') }}: {{ $status['message'] }}</p>
    @endif
    @if ($status['until'])
        <p class="fs-12 mb-1">{{ translate('the_stop_is_expected_to_end') }}: <span dir="ltr">{{ $status['until'] }} UTC</span></p>
    @endif

    {{--
        I2-17: moving the platform's DEFAULT storefront, which is an authorised and audited admin action and no longer only a console
        command. The service refuses a market that may not sell yet, so the form is offered only where it would be accepted; the market
        that IS the default offers the withdrawal instead, which puts the configured default back in force.
    --}}
    @if ($canMoveTheDefault || $canChangeTheLifecycle)
        <x-k.second-approver action="store_switch" :words="false" />
    @endif

    @if ($canMoveTheDefault)
        <div class="border-top pt-3 mt-3">
            @if ($storefront['is_default'])
                <form method="POST" action="{{ route('admin.storefronts.default.withdraw') }}">@csrf
                    <input type="hidden" name="_step" value="default-withdraw">
                    <label class="form-label fs-12" for="default-withdraw-reason">{{ translate('why_the_recorded_default_storefront_is_withdrawn') }}</label>
                    <input class="form-control form-control-sm mb-2" id="default-withdraw-reason" name="reason" required maxlength="191" value="{{ $typed('default-withdraw', 'reason') }}">
                    <x-k.step-up id="default-withdraw" />
                    <button class="btn btn-outline-secondary btn-sm" type="submit">{{ translate('withdraw_the_recorded_default_storefront') }}</button>
                </form>
            @elseif ($state === StorefrontLifecycle::ACTIVE && $unmet === [])
                <form method="POST" action="{{ route('admin.storefronts.default.change', $country) }}">@csrf
                    <input type="hidden" name="_step" value="default-{{ $country }}">
                    <label class="form-label fs-12" for="default-{{ $country }}-reason">{{ translate('why_it_becomes_the_default_storefront') }}</label>
                    <input class="form-control form-control-sm mb-2" id="default-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('default', 'reason') }}">
                    <p class="fs-12 text-muted mb-2">{{ translate('only_visitors_who_have_not_chosen_a_country_are_moved_and_every_order_balance_invoice_customer_and_stock_stays_with_its_own_country') }}</p>
                    <x-k.step-up :id="'default-' . $country" />
                    <button class="btn btn-outline-primary btn-sm" type="submit">{{ translate('make_this_the_default_storefront') }}</button>
                </form>
            @endif
        </div>
    @endif

    @if ($canChangeTheLifecycle)
        <div class="border-top pt-3 mt-3">
            @if ($state === StorefrontLifecycle::DRAFT)
                @if ($unmet === [])
                    <form method="POST" action="{{ route('admin.storefronts.ready', $country) }}">@csrf
                        <input type="hidden" name="_step" value="ready-{{ $country }}">
                        <label class="form-label fs-12" for="ready-{{ $country }}-reason">{{ translate('why_it_is_ready') }}</label>
                        <input class="form-control form-control-sm mb-2" id="ready-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('ready', 'reason') }}">
                        <button class="btn btn-primary btn-sm" type="submit">{{ translate('mark_ready') }}</button>
                    </form>
                @else
                    <p class="fs-12 text-muted mb-0">{{ translate('a_storefront_can_be_marked_ready_when_everything_above_is_met') }}</p>
                @endif
            @elseif ($state === StorefrontLifecycle::READY)
                <form method="POST" action="{{ route('admin.storefronts.activate', $country) }}">@csrf
                    <input type="hidden" name="_step" value="activate-{{ $country }}">
                    <label class="form-label fs-12" for="activate-{{ $country }}-reference">{{ translate('where_the_approval_is_written_down') }}</label>
                    <input class="form-control form-control-sm mb-2" id="activate-{{ $country }}-reference" name="reference" required maxlength="191" value="{{ $typed('activate', 'reference') }}">
                    <label class="form-label fs-12" for="activate-{{ $country }}-reason">{{ translate('why_it_is_activated') }}</label>
                    <input class="form-control form-control-sm mb-2" id="activate-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('activate', 'reason') }}">
                    <button class="btn btn-primary btn-sm" type="submit">{{ translate('activate_storefront') }}</button>
                </form>
            @elseif ($state === StorefrontLifecycle::PAUSED)
                <form method="POST" action="{{ route('admin.storefronts.resume', $country) }}" class="mb-3">@csrf
                    <input type="hidden" name="_step" value="resume-{{ $country }}">
                    <label class="form-label fs-12" for="resume-{{ $country }}-reason">{{ translate('why_it_sells_again') }}</label>
                    <input class="form-control form-control-sm mb-2" id="resume-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('resume', 'reason') }}">
                    <button class="btn btn-primary btn-sm" type="submit">{{ translate('resume_selling') }}</button>
                </form>
            @endif

            @if (in_array($state, [StorefrontLifecycle::ACTIVE, StorefrontLifecycle::PAUSED], true))
                <form method="POST" action="{{ route('admin.storefronts.pause', $country) }}">@csrf
                    <input type="hidden" name="_step" value="pause-{{ $country }}">
                    <label class="form-label fs-12" for="pause-{{ $country }}-mode">{{ translate('how_it_is_stopped') }}</label>
                    <select class="form-select form-select-sm mb-2" id="pause-{{ $country }}-mode" name="mode" required>
                        @foreach ($modesOfThisStorefront as $mode)
                            <option value="{{ $mode }}" @selected($typed('pause', 'mode') === $mode)>{{ translate('storefront_stop_mode_' . $mode) }}</option>
                        @endforeach
                    </select>
                    <label class="form-label fs-12" for="pause-{{ $country }}-message">{{ translate('what_its_customers_are_told') }}</label>
                    <textarea class="form-control form-control-sm mb-2" id="pause-{{ $country }}-message" name="message" rows="2" maxlength="500">{{ $typed('pause', 'message') }}</textarea>
                    <label class="form-label fs-12" for="pause-{{ $country }}-until">{{ translate('the_stop_is_expected_to_end') }} (UTC)</label>
                    <input class="form-control form-control-sm mb-2" id="pause-{{ $country }}-until" name="until" maxlength="16" dir="ltr" placeholder="2026-12-01 08:00" value="{{ $typed('pause', 'until') }}">
                    <label class="form-label fs-12" for="pause-{{ $country }}-reason">{{ translate('why_it_is_stopped') }}</label>
                    <input class="form-control form-control-sm mb-2" id="pause-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('pause', 'reason') }}">
                    <button class="btn btn-outline-danger btn-sm" type="submit">{{ $state === StorefrontLifecycle::PAUSED ? translate('change_how_it_is_stopped') : translate('pause_storefront') }}</button>
                </form>
            @endif
        </div>
    @endif
</x-k.card>
