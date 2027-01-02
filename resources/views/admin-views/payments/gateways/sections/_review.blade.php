@php($never = static fn (?\DateTimeInterface $moment): string => $moment === null ? translate('not_known') : dateForItsReaders($moment, 'j M, H:i'))
@php($running = collect($assignments)->filter(static fn (array $tie): bool => $tie['on'] && ($draft->content->accounts[$tie['account']]['on'] ?? false)))
@php($steps = [
    ['the_connector_is_there', $gateway->standing->mayStartAPayment()],
    ['an_account_with_its_keys', collect($accounts)->contains(static fn ($account): bool => $account->keysHeld !== [])],
    ['the_provider_was_asked_and_knows_it', collect($row->checks)->contains(static fn ($check): bool => $check->asked && $check->passed)],
    ['it_serves_a_market', $running->isNotEmpty()],
    ['nothing_stands_in_its_way', $running->isNotEmpty() && $refusals === []],
])
<section class="k-pane k-pay-review">
    @if ($gateway->standing->mayStartAPayment() || $gateway->fields !== [])
        <h2 class="k-title">{{ translate('what_is_ready') }}</h2>
        <ol class="k-pay-ready">
            @foreach ($steps as [$step, $isDone])
                <li @class(['is-done' => $isDone])><i aria-hidden="true">@if ($isDone)<x-k.icon name="check" :size="14" />@endif</i><span>{{ \App\Services\Payments\Panel\WordsOfPaying::named($step) }}</span><small>{{ translate($isDone ? 'yes' : 'not_yet') }}</small></li>
            @endforeach
        </ol>
        @foreach ($refusals as $key => $refusal)<p class="k-pay-row__wrong">{{ $words->row(section: 'assignments', key: $key) }}: {{ \App\Services\Payments\Panel\WordsOfPaying::named($refusal->words) }}</p>@endforeach
    @endif
    @if (\App\Services\Payments\Panel\PaymentPanelPermissionService::seesAccounts() && $accounts !== [])
        <div class="k-account__do">
            @foreach ($accounts as $id => $account)<x-k.button size="sm" :href="route('admin.payments.gateways.accounts.contract', ['account' => $id]) . '#test'">{{ translate('test_if_it_fits') }}: {{ $account->label }}</x-k.button>@endforeach
        </div>
    @endif
    <x-k.facts class="k-pay-heard" :items="[
        [translate('last_trial_payment'), $row->news->lastTrialAt === null ? translate('not_known') : sideBySide([translate($row->news->lastTrialPassed ? 'passed' : 'failed'), $never($row->news->lastTrialAt)])],
        [translate('open_payment_attempts'), $row->news->openAttempts ?? translate('not_known')],
        [translate('last_notification'), $never($row->news->lastNotification)],
        [translate('oldest_settlement_that_does_not_agree'), $never($row->news->oldestUnmatchedSettlement)],
    ]" />
    @if ($gateway->capabilities !== [])
        <h3>{{ translate('what_this_gateway_can_do') }}</h3>
        <ul class="k-pay-can">@foreach ($gateway->capabilities as $capability)<li>{{ \App\Services\Payments\Panel\WordsOfPaying::capability($capability->value) }}</li>@endforeach</ul>
    @endif
</section>
<section class="k-pane k-pay-pad">
    <h2 class="k-title">{{ translate('last_changes') }}</h2>
    @forelse ($changes as $touched)
        <article class="k-pay-was">
            <header><a href="{{ route('admin.payments.gateways.history', ['version' => $touched['version']->version]) }}">{{ translate('version') }} <b class="k-num">{{ $touched['version']->version }}</b></a><span>{{ sideBySide([$touched['version']->adminName, $never($touched['version']->publishedAt), $touched['version']->words]) }}</span></header>
            @include('admin-views.payments.gateways._changes', ['changes' => $touched['changes']])
        </article>
    @empty
        <p class="k-pay-quiet">{{ translate('nothing_was_published_about_it_yet') }}</p>
    @endforelse
</section>
