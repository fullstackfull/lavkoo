@extends('layouts.admin.app')

@section('title', translate('abandoned_cart_recovery'))

@use('App\Services\Marketing\MarketingConsent')
@use('App\Services\Retention\CartReminderChannels')

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')

        <form class="k-openform" data-k-bench action="{{ route('admin.business-settings.abandoned-cart.update') }}" method="post">
            @csrf
            <section class="k-pane k-night k-basketroad" data-k-part="{{ translate('abandoned_cart_recovery') }}">
                <header class="k-basketroad__head form-group">
                    <h2><label for="abandoned-cart-status">{{ translate('abandoned_cart_reminder_status') }}</label></h2>
                    <label class="switcher" for="abandoned-cart-status">
                        <input type="checkbox" class="switcher_input" id="abandoned-cart-status" name="status" value="1" {{ $enabled ? 'checked' : '' }}>
                        <span class="switcher_control"></span>
                    </label>
                    <p>{{ translate('send_reminder_emails_to_customers_who_left_items_in_their_cart') }}</p>
                </header>

                <ol class="k-basketroad__way" data-k-follows="status" data-k-hours="idle_hours max_age_hours">
                    <li>
                        <x-k.scene name="bag_full" :height="104" />
                        <h3>{{ translate('the_basket_is_left') }}</h3>
                        <p>{{ translate('the_customer_put_something_in_and_went_away') }}</p>
                    </li>
                    <li class="form-group">
                        <x-k.scene name="bell" :height="104" />
                        <h3><label for="idle-hours">{{ translate('the_reminder_goes_out_after') }}</label></h3>
                        <span class="k-basketroad__hours"><input type="number" class="form-control" id="idle-hours" name="idle_hours" min="1" max="720" required data-k-name="{{ translate('idle_hours_before_a_cart_is_considered_abandoned') }}" value="{{ old('idle_hours', $idleHours) }}"> <x-k.counted of="hour" field="idle_hours" :count="old('idle_hours', $idleHours)" /></span>
                        <p data-k-in-days="idle_hours" data-word="{{ translate('in_days') }}" hidden></p>
                    </li>
                    <li class="form-group">
                        <x-k.scene name="candle_out" :height="104" />
                        <h3><label for="max-age-hours">{{ translate('and_none_is_sent_any_more_after') }}</label></h3>
                        <span class="k-basketroad__hours"><input type="number" class="form-control" id="max-age-hours" name="max_age_hours" min="2" max="8760" required data-k-name="{{ translate('stop_reminding_after_hours') }}" value="{{ old('max_age_hours', $maxAgeHours) }}"> <x-k.counted of="hour" field="max_age_hours" :count="old('max_age_hours', $maxAgeHours)" /></span>
                        <p data-k-in-days="max_age_hours" data-word="{{ translate('in_days') }}" hidden></p>
                    </li>
                </ol>
                <p class="k-basketroad__wrong" role="alert" hidden>{{ translate('the_stop_reminding_hours_must_be_greater_than_the_idle_hours') }}</p>
                @if (!is_null($pending))
                    <p class="k-basketroad__now">{{ translate('carts_matching_these_thresholds_right_now') }}: <b class="k-num">{{ number_format($pending) }}</b></p>
                @endif
            </section>

            <div class="k-basketsides">
                <section class="k-pane k-which" data-k-part="{{ translate('which_baskets') }}">
                    <h2>{{ translate('which_baskets') }}</h2>
                    <x-k.line :label="translate('minimum_cart_value_to_send_a_reminder')" for="minimum-cart-value" kind="middle">
                        <span class="k-unit k-short">
                            <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" min="0" class="form-control" id="minimum-cart-value" name="minimum_cart_value" required value="{{ old('minimum_cart_value', $minimumValue) }}">
                            <span class="k-unit__of">{{ getCurrencySymbol(currencyCode: getCurrencyCode()) }}</span>
                        </span>
                    </x-k.line>
                    <x-k.line :label="translate('include_guest_carts')" for="abandoned-cart-guests" :hint="translate('guest_reminders_use_the_email_typed_at_checkout_enable_only_if_your_policy_allows_it')" kind="switch">
                        <label class="switcher" for="abandoned-cart-guests">
                            <input type="checkbox" class="switcher_input" id="abandoned-cart-guests" name="include_guests" value="1" {{ $includeGuests ? 'checked' : '' }}>
                            <span class="switcher_control"></span>
                        </label>
                    </x-k.line>
                    <x-k.line :label="translate('how_the_reminder_reaches_them')" :hint="translate($channelsWaitForConsent ? 'push_and_whatsapp_carry_no_reminder_until_the_shop_asks_customers_for_their_consent' : 'one_reminder_goes_by_one_channel_the_first_that_reaches_the_customer_and_that_they_agreed_to')" kind="whole">
                        <div class="k-answers">
                            @foreach (CartReminderChannels::ALL as $channel)
                                <label class="k-answer"><input type="checkbox" name="channels[]" value="{{ $channel }}" @checked(in_array($channel, old('channels', $channels), true))><span>{{ translate($channel === MarketingConsent::CHANNEL_PUSH ? 'push_notification' : $channel) }}</span></label>
                            @endforeach
                        </div>
                    </x-k.line>
                    <x-k.line :label="translate('the_second_reminder_waits_after_the_first')" for="hours-between" kind="middle">
                        <span class="k-unit k-short"><input type="number" class="form-control" id="hours-between" name="hours_between" min="1" max="720" required value="{{ old('hours_between', $hoursBetween) }}"><x-k.counted class="k-unit__of" of="hour" field="hours_between" :count="old('hours_between', $hoursBetween)" /></span>
                    </x-k.line>
                    <x-k.line :label="translate('the_most_reminders_one_customer_gets_in_seven_days')" for="most-reminders" :hint="translate('zero_means_no_limit')" kind="middle">
                        <span class="k-unit k-short"><input type="number" class="form-control" id="most-reminders" name="most" min="0" max="50" required value="{{ old('most', $most) }}"></span>
                    </x-k.line>
                </section>

                <section class="k-cameback" aria-labelledby="what-came-back">
                    <h2 id="what-came-back">{{ translate('what_came_back') }}</h2>
                    @if ($came['reminders'] === 0)
                        <p class="k-cameback__none">{{ translate('no_reminders_have_been_sent_yet') }}</p>
                    @endif
                    <dl>
                        @foreach ([
                            ['label' => translate('carts_that_were_reminded'), 'count' => $came['carts']],
                            ['label' => translate('opened_from_the_reminder'), 'count' => $came['clicked']],
                            ['label' => translate('bought_after_opening_it'), 'count' => $came['after_a_click']],
                            ['label' => translate('bought_without_opening_it'), 'count' => $came['anyway']],
                        ] as $step)
                            <div style="--k-share: {{ $came['carts'] ? round($step['count'] / $came['carts'], 3) : 0 }}">
                                <dt>{{ $step['label'] }}</dt>
                                <dd class="k-num">{{ number_format($step['count']) }}</dd>
                            </div>
                        @endforeach
                        <div class="is-worth">
                            <dt>{{ translate('value_of_what_was_bought_after_opening_it') }}</dt>
                            <dd class="k-num">
                                @forelse ($came['worth'] as $currency => $worth)
                                    <span class="d-block" dir="ltr">{{ amountWithCode(amount: $worth['after_a_click'], currencyCode: $currency) }}</span>
                                @empty
                                    0
                                @endforelse
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>

            <details class="k-machine">
                <summary>{{ translate('for_whoever_looks_after_the_server') }}<x-k.icon name="chevron-down" :size="16" /></summary>
                <h3>{{ translate('test_without_sending') }}</h3>
                <pre dir="ltr" tabindex="0"><code>php artisan cart:remind-abandoned --dry-run</code></pre>
                <h3>{{ translate('run_it_from_cron') }}</h3>
                <pre dir="ltr" tabindex="0"><code>0 * * * * cd {{ base_path() }} &amp;&amp; php artisan cart:remind-abandoned</code></pre>
            </details>

            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('save') }}</button>
            </x-k.save>
        </form>
    </div>
@endsection
