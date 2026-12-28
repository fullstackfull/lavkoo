{{-- What the shop gets from Firebase, and which of the three has what it needs. --}}
@php
    $values = (array) (is_array($configData ?? null) || is_object($configData ?? null) ? $configData : (getWebConfig('fcm_credentials') ?: []));
    $needed = ['apiKey', 'authDomain', 'projectId', 'storageBucket', 'messagingSenderId', 'appId'];
    $there = count(array_filter($needed, fn (string $name): bool => filled($values[$name] ?? '')));
    $codes = $firebaseOTPVerification ?? [];
    $sendsToPhones = filled(getWebConfig('push_notification_key'));
    $lamps = [
        ['icon' => 'phone', 'name' => translate('notices_on_the_phones_of_the_app'), 'lit' => $sendsToPhones, 'said' => $sendsToPhones ? translate('the_service_account_is_here') : translate('the_service_account_is_missing'), 'to' => route('admin.third-party.firebase-configuration.setup') . '#k-fire-account'],
        ['icon' => 'globe', 'name' => translate('notices_in_the_browser'), 'lit' => $there === count($needed), 'said' => translate('values_that_are_there') . ': ' . $there . ' / ' . count($needed), 'to' => route('admin.third-party.firebase-configuration.setup') . '#k-fire-values'],
        ['icon' => 'lock', 'name' => translate('codes_for_signing_in'), 'lit' => ($codes['status'] ?? 0) == 1 && filled($codes['web_api_key'] ?? ''), 'said' => ($codes['status'] ?? 0) == 1 ? (filled($codes['web_api_key'] ?? '') ? translate('switched_on') : translate('switched_on_but_its_key_is_missing')) : translate('switched_off'), 'to' => route('admin.third-party.firebase-configuration.authentication')],
    ];
    $lit = count(array_filter($lamps, fn (array $lamp): bool => $lamp['lit']));
@endphp
<section class="k-pane k-night k-stage k-fire" aria-labelledby="k-fire-name">
    <div class="k-fire__said">
        <x-k.scene :name="$lit ? 'bell' : 'candle_out'" :height="128" />
        <div>
            <h2 id="k-fire-name">{{ $lit === count($lamps) ? translate('firebase_carries_all_three') : translate('firebase_waits_for_what_is_missing') }}</h2>
            @if (filled($values['projectId'] ?? '') && config('app.mode') != 'demo')<p>{{ translate('Project_ID') }}: <b dir="ltr">{{ $values['projectId'] }}</b></p>@endif
        </div>
    </div>
    <ul class="k-fire__lamps">
        @foreach ($lamps as $lamp)
            <li @class(['is-lit' => $lamp['lit']])>
                <a href="{{ $lamp['to'] }}"><span class="k-fire__bulb"><x-k.icon :name="$lamp['icon']" :size="21" /></span><span><b>{{ $lamp['name'] }}</b><small>{{ $lamp['said'] }}</small></span></a>
            </li>
        @endforeach
    </ul>
</section>
