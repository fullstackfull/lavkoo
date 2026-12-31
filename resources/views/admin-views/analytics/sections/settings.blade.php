{{-- What is measured of live visitors, and for how long it is kept. What is stored wins over the environment, and the environment over what the shop was shipped with. Beside the rules stands the line that a visit
     leaves behind, and it changes with the rules; below them stand the facts there is nothing to decide about. --}}
@use('App\Services\Privacy\ConsentRules')
@use('App\Services\Privacy\FormerlyClosedAccounts')
@php
    $values = $data['values'];
    $isAskedFirst = app(ConsentRules::class)->ofThisShop() === ConsentRules::ASK_FIRST;
    $groups = [
        [translate('when_a_visitor_is_asked'), [ConsentRules::RULE]],
        [translate('whether_a_visit_is_measured'), ['analytics_enabled', 'analytics_respect_do_not_track', 'analytics_require_consent']],
        [translate('what_is_kept_of_it'), ['analytics_mask_ip', 'analytics_store_country', \App\Services\Analytics\WayToTheBasket::SWITCH]],
        [translate('what_counts_in_the_reports'), ['analytics_exclude_bots', 'analytics_exclude_internal', 'analytics_session_gap_minutes', 'analytics_engaged_after_seconds']],
        [translate('how_long_data_is_kept'), ['analytics_retention_event_days', 'analytics_retention_session_days', 'analytics_retention_daily_days', 'closed_account_conversations_days', FormerlyClosedAccounts::IS_CLEARED]],
    ];
    $fields = $data['fields'] ?? [];
    $others = array_diff(array_keys($fields), ...array_column($groups, 1));
    $groups = $others === [] ? $groups : [...$groups, [translate('others'), $others]];
    $lasts = [
        [translate('raw_events'), $values['analytics_retention_event_days']],
        [translate('visits'), $values['analytics_retention_session_days']],
        [translate('daily_rollups'), $values['analytics_retention_daily_days']],
    ];
    $longest = max(1, ...array_map(static fn (array $one): int => (int) $one[1], $lasts));
@endphp
<x-k.bench>
    <form action="{{ route('admin.settings.policies.update', ['group' => 'analytics']) }}" method="post" class="k-pane k-sheet k-rules">
        @csrf
        <h2 class="visually-hidden">{{ translate('what_this_shop_measures') }}</h2>
        @foreach ($groups as [$title, $keys])
            @continue(array_intersect($keys, array_keys($fields)) === [])
            <fieldset>
                <legend>{{ $title }}</legend>
                @foreach ($keys as $key)
                    @continue(!isset($fields[$key]))
                    @php($isASwitch = $fields[$key]['type'] === 'toggle')
                    <x-k.line :label="translate($fields[$key]['label'])" :for="$key" :kind="match ($fields[$key]['type']) { 'toggle' => 'switch', 'choice_by_country' => 'whole', default => 'middle' }" :hint="empty($fields[$key]['help']) ? null : translate($fields[$key]['help'])">
                        @if ($key === FormerlyClosedAccounts::IS_CLEARED && ($left = $data['left_by_formerly_closed_accounts'] ?? null) !== null)
                            <x-slot:ask>
                                <p class="k-line__hint">{{ $left['accounts'] === 0 ? translate('nothing_is_left_of_accounts_closed_before_the_shop_kept_a_list_of_them') : strtr(translate('accounts_that_are_gone_:accounts_records_deleted_at_most_:rows'), [':accounts' => number_format($left['accounts']), ':rows' => number_format($left['rows'])]) }}</p>
                                <p class="k-line__hint">{{ strtr(translate('while_it_is_on_:count_accounts_a_night_and_a_line_in_the_audit_log'), [':count' => number_format(FormerlyClosedAccounts::ACCOUNTS_IN_A_NIGHT)]) }}</p>
                            </x-slot:ask>
                        @endif
                        @if ($isASwitch)
                            <input type="hidden" name="{{ $key }}" value="0">
                            <label class="switcher"><input type="checkbox" class="switcher_input" id="{{ $key }}" name="{{ $key }}" value="1" @checked(old($key, $values[$key]))><span class="switcher_control"></span></label>
                        @endif
                        @includeUnless($isASwitch, 'admin-views.settings.partials._policy-field', ['key' => $key, 'field' => $fields[$key], 'value' => $values[$key]])
                        @error("$key.*")<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                        @error($key)<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                    </x-k.line>
                @endforeach
            </fieldset>
        @endforeach
        <x-k.step-up id="policies-analytics" />
        <x-k.save><button class="k-btn k-btn--primary">{{ translate('save') }}</button></x-k.save>
    </form>
    <x-slot:side>
        <section class="k-leaves" aria-label="{{ translate('what_a_visit_leaves_behind') }}">
            <h3>{{ translate('what_a_visit_leaves_behind') }}</h3>
            <p class="k-leaves__nothing" data-k-when="!analytics_enabled" @if ($values['analytics_enabled']) hidden @endif>{{ translate('nothing_at_all') }}</p>
            <dl data-k-when="analytics_enabled" @if (!$values['analytics_enabled']) hidden @endif>
                <div><dt>{{ translate('visitor') }}</dt><dd><code dir="ltr">f3a9…71c</code><small>{{ translate('a_random_number_in_a_cookie') }}</small></dd></div>
                <div><dt>{{ translate('page') }}</dt><dd>{{ translate('the_page_of_a_product') }}</dd></div>
                <div><dt>{{ translate('device') }}</dt><dd>{{ translate('a_phone') }}</dd></div>
                <div><dt>{{ translate('ip_address') }}</dt><dd><span data-k-when="analytics_mask_ip" @if (!$values['analytics_mask_ip']) hidden @endif><code dir="ltr">203.0.113.<s>25</s></code><small>{{ translate('masked_to_the_network_then_hashed') }}</small></span><span data-k-when="!analytics_mask_ip" @if ($values['analytics_mask_ip']) hidden @endif><code dir="ltr">203.0.113.25</code><small>{{ translate('hashed_only') }}</small></span></dd></div>
                <div><dt>{{ translate('country') }}</dt><dd><span data-k-when="analytics_store_country" @if (!$values['analytics_store_country']) hidden @endif>{{ $data['country_header'] ? translate('the_country_the_network_tells') : translate('Not_Configured') }}</span><span class="is-none" data-k-when="!analytics_store_country" @if ($values['analytics_store_country']) hidden @endif>{{ translate('not_stored') }}</span></dd></div>
                <div><dt>{{ translate('precise_location') }}</dt><dd class="is-none">{{ translate('never_stored') }}</dd></div>
                <div><dt>{{ translate('name_and_email') }}</dt><dd class="is-none">{{ translate('never_stored') }}</dd></div>
            </dl>
        </section>
    </x-slot:side>
</x-k.bench>

<section class="k-pane k-rule-facts">
    <div>
        <h2 class="k-title">{{ translate('what_is_collected') }}</h2>
        <x-k.facts :lines="true" :items="[
            [translate('measuring_visits'), $values['analytics_enabled'] ? translate('switched_on') : translate('switched_off')],
            [translate('bots_excluded_from_reports'), $values['analytics_exclude_bots'] ? translate('yes') : translate('no')],
            [translate('staff_excluded_from_reports'), $values['analytics_exclude_internal'] ? translate('yes') : translate('no')],
            [translate('a_visit_ends_after'), strtr(translate('after_:time_without_a_move'), [':time' => countOf(of: 'minute', count: (int) $values['analytics_session_gap_minutes'])])],
            [translate('engaged_after'), strtr(translate('after_:time_or_a_second_page'), [':time' => countOf(of: 'second', count: (int) $values['analytics_engaged_after_seconds'])])],
        ]" />
    </div>
    <div>
        <h2 class="k-title">{{ translate('privacy') }}</h2>
        <x-k.facts :lines="true" :items="[
            [translate('ip_addresses'), $values['analytics_mask_ip'] ? translate('masked_to_the_network_then_hashed') : translate('hashed_only')],
            [translate('precise_location'), translate('never_stored')],
            [translate('country'), $values['analytics_store_country'] ? ($data['country_header'] ?: translate('Not_Configured')) : translate('not_stored')],
            [translate('fingerprinting'), translate('none_identity_is_a_random_first_party_cookie_the_visitor_can_clear')],
            [translate('do_not_track_and_global_privacy_control'), $values['analytics_respect_do_not_track'] ? translate('honoured_such_visits_are_not_recorded') : translate('not_honoured')],
            [translate('cookie_consent'), $isAskedFirst ? translate('required_before_anything_is_recorded') : translate('not_required')],
        ]" />
        <p class="k-note">{{ translate('event_properties_pass_through_the_same_redactor_the_monitoring_system_uses_so_a_password_an_otp_a_token_or_a_card_number_cannot_reach_these_tables') }}</p>
    </div>
    <div class="k-rule-facts__wide">
        <h2 class="k-title">{{ translate('how_many_days_it_is_kept') }}</h2>
        <ul class="k-lasts">@foreach ($lasts as [$what, $days])<li style="--k-share: {{ round(100 * $days / $longest, 1) }}%"><span>{{ $what }}</span><i aria-hidden="true"></i><b class="k-num">{{ number_format($days) }}</b></li>@endforeach</ul>
        <p class="k-note">{{ translate('pruning_runs_nightly_with_the_rollup_and_deletes_in_chunks_rather_than_one_table_locking_statement') }}</p>
    </div>
</section>
