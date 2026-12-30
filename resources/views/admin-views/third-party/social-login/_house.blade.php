{{-- One house that vouches for a customer: whether its button is on the door, the address it sends back to, and its keys. --}}
@use('App\Services\Identity\WhoAProviderVouchesFor')
@php $isDemo = config('app.mode') == 'demo'; $of = 'house-' . $house; $namesItsClient = in_array($house, WhoAProviderVouchesFor::HOUSES_THAT_NAME_THE_APP, true); $takesEveryApp = in_array($house, WhoAProviderVouchesFor::housesThatDoNotAskForWhom(), true); @endphp
<form action="{{ $isApple ? route('admin.third-party.social-login.update-apple', [$house]) : route('admin.third-party.social-login.update', [$house]) }}" method="post" enctype="multipart/form-data" @class(['k-house', 'is-on' => $isOnTheDoor, 'form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate' => $isApple]) @if ($isApple) novalidate @endif>
    @csrf
    <div class="view-details-container">
        <header class="k-house__head">
            <span class="k-house__mark">@if ($mark)<img src="{{ dynamicAsset(path: 'public/assets/back-end/img/' . $mark) }}" alt="">@endif</span>
            <div>
                <h3><bdi>{{ $name }}</bdi></h3>
                <p @class(['is-good' => $isOnTheDoor && $hasKeys, 'is-bad' => $isOnTheDoor && ! $hasKeys])>
                    @if ($isOnTheDoor && $hasKeys) {{ translate('its_button_is_on_the_door') }}
                    @elseif ($isOnTheDoor) {{ translate('its_button_is_on_the_door_but_a_key_is_missing') }}
                    @elseif ($hasKeys) {{ translate('its_keys_are_here_but_the_button_is_not_on_the_door') }}
                    @else {{ translate('no_key_yet') }}
                    @endif
                </p>
                @if ($takesEveryApp)<p class="is-bad">{{ translate('until_the_client_ids_of_your_apps_are_entered_a_sign_in_made_for_another_app_is_taken_too') }}</p>@endif
            </div>
            <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-bs-toggle="modal" data-bs-target="#{{ $house }}-modal"><x-k.icon name="help" :size="16" />{{ translate('Get_Credential_Setup') }}</button>
            <button type="button" class="k-btn k-btn--secondary k-btn--sm view-btn"><x-k.icon name="key" :size="15" />{{ translate('the_keys') }}</button>
        </header>
        <div class="view-details k-house__open">
            <div class="k-copy">
                <span class="k-copy__name">{{ translate('the_address_you_give_them') }}</span>
                <code id="id_{{ $house }}" dir="ltr">{{ url('/') }}/customer/auth/login/{{ $house }}/callback</code>
                <button type="button" class="k-btn k-btn--secondary k-btn--sm copy-to-clipboard" data-id="#id_{{ $house }}"><x-k.icon name="copy" :size="15" />{{ translate('copy') }}</button>
            </div>
            <div class="k-fields">
                <x-k.field :label="translate('store_Client_ID')" :for="$of . '-id'">
                    <input type="text" id="{{ $of }}-id" dir="ltr" autocomplete="off" class="form-control" name="client_id" value="{{ $isDemo ? '' : ($service['client_id'] ?? '') }}">
                </x-k.field>
                @if ($isApple)
                    <x-k.field :label="translate('team_id')" :for="$of . '-team'">
                        <input type="text" id="{{ $of }}-team" dir="ltr" autocomplete="off" class="form-control" name="team_id" value="{{ $isDemo ? '' : ($service['team_id'] ?? '') }}">
                    </x-k.field>
                    <x-k.field :label="translate('key_ID')" :for="$of . '-key'">
                        <input type="text" id="{{ $of }}-key" dir="ltr" autocomplete="off" class="form-control" name="key_id" value="{{ $isDemo ? '' : ($service['key_id'] ?? '') }}">
                    </x-k.field>
                    <x-k.field :label="translate('choose_updated_file')" for="customFileUpload" :hint="filled($service['service_file'] ?? '') ? translate('a_key_file_is_already_kept') : translate('no_key_file_is_kept_yet')">
                        <input type="file" data-picture="apple_key" class="form-control" name="service_file" accept=".p8" id="customFileUpload">
                    </x-k.field>
                @else
                    <x-k.field :label="translate('store_Client_Secret_Key')" :for="$of . '-secret'">
                        <div class="input-group" dir="ltr">
                            <input type="password" id="{{ $of }}-secret" autocomplete="off" class="form-control" name="client_secret" value="{{ $isDemo ? '' : app(\App\Services\Settings\MaskedCredentials::class)->shown(key: 'client_secret', value: $service['client_secret'] ?? '') }}">
                            <div class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                        </div>
                    </x-k.field>
                    @if ($namesItsClient)
                        <x-k.field class="k-field--wide" :label="translate('client_ids_of_your_apps')" :for="$of . '-apps'" :hint="translate('one_on_each_line_once_they_stand_here_a_sign_in_made_for_any_other_app_is_refused')">
                            <textarea id="{{ $of }}-apps" dir="ltr" rows="3" autocomplete="off" class="form-control" name="{{ WhoAProviderVouchesFor::APP_CLIENTS }}">{{ $isDemo ? '' : ($service[WhoAProviderVouchesFor::APP_CLIENTS] ?? '') }}</textarea>
                        </x-k.field>
                    @endif
                @endif
            </div>
            @if ($isApple)<x-media-guide for="apple_key" />@endif
            <x-k.step-up :id="'social-login-' . $house" action="credential_change" />
            <x-k.save>
                <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                <button type="{{ $isDemo ? 'button' : 'submit' }}" class="k-btn k-btn--primary {{ $isDemo ? 'call-demo-alert' : '' }}">{{ translate('save') }}</button>
            </x-k.save>
        </div>
    </div>
</form>
