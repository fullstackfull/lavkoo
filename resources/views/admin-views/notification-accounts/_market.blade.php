{{-- One market's accounts: what every channel holds on the first line, the mail account and a trial of it when it is unfolded. --}}
@php
    $code = $row['country'];
    $mail = $row['channels'][$mailChannel];
    $state = $mail['configured'] ? ($mail['active'] ? translate('in_use') : translate('switched_off')) : ($row['is_shared'] ? translate('leaves_through_the_mail_settings_of_the_shop') : translate('Not_Configured'));
@endphp
<details class="k-marketrow" id="market-{{ $code }}" {{ $open ? 'open' : '' }}>
    <summary>
        <x-k.flag :market="$code" :size="34" />
        <span class="k-marketrow__name"><b>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $code) }}</b><small>{{ $row['is_shared'] ? translate('this_is_the_shared_account_every_market_without_one_of_its_own_uses') : ($mail['configured'] ? translate('this_market_has_an_account_of_its_own') : translate('sends_through_the_shared_account')) }}</small></span>
        <span class="k-marketrow__channels">
            @foreach ($channels as $channel)
                @php($account = $row['channels'][$channel])
                <span @class(['is-on' => $account['configured'] && $account['active']]) title="{{ $marks[$channel]['name'] ?? $channel }}: {{ $account['configured'] ? ($account['active'] ? translate('in_use') : translate('switched_off')) : translate('Not_Configured') }}"><x-k.icon :name="$marks[$channel]['icon'] ?? 'mail'" :size="17" />@if (($row['recording_attempts'] ?? false) && ($account['undelivered'] ?? 0) > 0)<i>{{ $account['undelivered'] }}</i>@endif</span>
            @endforeach
        </span>
        <span @class(['k-marketrow__state', 'is-good' => $mail['configured'] && $mail['active']])>{{ translate('email') }}: {{ $state }}</span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-marketrow__inside">
        <div class="k-marketrow__held">
            <h3>{{ translate('what_is_kept_for_this_market') }}</h3>
            <dl>
                @foreach ($channels as $channel)
                    @php($account = $row['channels'][$channel])
                    <div>
                        <dt><x-k.icon :name="$marks[$channel]['icon'] ?? 'mail'" :size="17" />{{ $marks[$channel]['name'] ?? $channel }}</dt>
                        <dd>
                            @if ($account['configured'] && count($account['settings']) > 0)
                                @foreach ($account['settings'] as $name => $value)
                                    <span>{{ $names[$name] ?? str_replace('_', ' ', $name) }}: <bdi dir="ltr">{{ is_scalar($value) ? $value : json_encode($value) }}</bdi></span>
                                @endforeach
                            @endif
                            @foreach ($account['credentials_present'] as $name)
                                <span>{{ $names[$name] ?? str_replace('_', ' ', $name) }}: &bull;&bull;&bull;&bull;&bull;&bull;</span>
                            @endforeach
                            @if ((! $account['configured'] || count($account['settings']) === 0) && count($account['credentials_present']) === 0)<span>{{ translate('nothing_is_stored') }}</span>@endif
                            {{-- I1-09: an account can be configured, active and WRONG, and that used to read here exactly like a working one, because both senders swallowed their failure where it happened. --}}
                            <span @class(['is-bad' => ($row['recording_attempts'] ?? false) && ($account['undelivered'] ?? 0) > 0])>{{ translate('undelivered') }}: {{ ($row['recording_attempts'] ?? false) ? ($account['undelivered'] ?? 0) : translate('not_recorded_yet') }}</span>
                        </dd>
                    </div>
                @endforeach
            </dl>
        </div>
        <div class="k-marketrow__form">
            <form action="{{ route('admin.notification-accounts.mail.save') }}" method="post">
                @csrf
                <input type="hidden" name="country" value="{{ $code }}">
                <h3>{{ translate('mail_account') }}</h3>
                <div class="k-fields">
                    <x-k.field :label="translate('host')" :for="'host-' . $code"><input type="text" dir="ltr" class="form-control" id="host-{{ $code }}" name="host" value="{{ $mail['settings']['host'] ?? '' }}" placeholder="smtp.example.com"></x-k.field>
                    <x-k.field :label="translate('port')" :for="'port-' . $code"><input type="number" dir="ltr" class="form-control" id="port-{{ $code }}" name="port" value="{{ $mail['settings']['port'] ?? '' }}" placeholder="587"></x-k.field>
                    <x-k.field :label="translate('encryption')" :for="'encryption-' . $code">
                        <select class="form-control" id="encryption-{{ $code }}" name="encryption">
                            <option value="">{{ translate('none') }}</option>
                            <option value="tls" {{ ($mail['settings']['encryption'] ?? '') === 'tls' ? 'selected' : '' }}>TLS</option>
                            <option value="ssl" {{ ($mail['settings']['encryption'] ?? '') === 'ssl' ? 'selected' : '' }}>SSL</option>
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('from_address')" :for="'from-' . $code"><input type="email" dir="ltr" class="form-control" id="from-{{ $code }}" name="from_address" value="{{ $mail['settings']['from_address'] ?? '' }}"></x-k.field>
                    <x-k.field :label="translate('username')" :for="'username-' . $code"><input type="text" dir="auto" class="form-control" id="username-{{ $code }}" name="username" autocomplete="off" placeholder="{{ in_array('username', $mail['credentials_present'], true) ? translate('stored_leave_blank_to_keep_it') : '' }}"></x-k.field>
                    <x-k.field :label="translate('password')" :for="'password-' . $code"><input type="password" dir="auto" class="form-control" id="password-{{ $code }}" name="password" autocomplete="new-password" placeholder="{{ in_array('password', $mail['credentials_present'], true) ? translate('stored_leave_blank_to_keep_it') : '' }}"></x-k.field>
                </div>
                <p class="k-marketrow__note">{{ translate('a_stored_secret_is_never_shown_again_leave_the_field_blank_to_keep_it') }}</p>
                @foreach ($mail['credentials_present'] as $name)
                    <label class="k-marketrow__tick" for="forget-{{ $code }}-{{ $name }}"><input class="form-check-input" type="checkbox" name="forget[]" value="{{ $name }}" id="forget-{{ $code }}-{{ $name }}">{{ translate('clear_the_stored_secret') }}: {{ $names[$name] ?? $name }}</label>
                @endforeach
                <label class="k-marketrow__tick" for="active-{{ $code }}"><input class="form-check-input" type="checkbox" name="active" value="1" id="active-{{ $code }}" {{ $mail['active'] || !$mail['configured'] ? 'checked' : '' }}>{{ translate('use_this_account_for_this_markets_email') }}</label>
                <x-k.step-up :id="'mail-account-' . $code" action="credential_change" />
                <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
            </form>
            <form action="{{ route('admin.notification-accounts.mail.test') }}" method="post" class="k-marketrow__try">
                @csrf
                <input type="hidden" name="country" value="{{ $code }}">
                <h3>{{ translate('send_test_mail') }}</h3>
                <p class="k-marketrow__note">{{ translate('the_mail_servers_own_answer_is_shown_whether_it_accepted_the_message_or_refused_it') }}</p>
                <div class="k-trial">
                    <input type="email" dir="auto" class="form-control" id="test-email-{{ $code }}" name="email" required placeholder="{{ translate('type_mail_address') }}" aria-label="{{ translate('type_mail_address') }}">
                    <button type="submit" class="k-btn k-btn--secondary"><x-k.icon name="send" :size="16" />{{ translate('send_mail') }}</button>
                </div>
            </form>
        </div>
    </div>
</details>
