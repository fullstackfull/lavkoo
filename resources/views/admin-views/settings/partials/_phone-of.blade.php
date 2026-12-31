{{-- One person who may manage the shop from the phone. Expects one entry of PhoneAccessOfThePanel::people(), `state`, `markets` and `rooms`. --}}
@php
    use App\Services\PlatformAdmin\PhoneKeys;
    use App\Services\Staff\AdminStepUp;
    use App\Services\Storefront\StorefrontChoice;

    $keys = $grant->capabilityList();
    $its = $grant->countryList();
    $factorSays = ['active' => 'the_second_factor_is_in_force', 'pending' => 'the_second_factor_waits_for_its_first_code', 'none' => 'no_second_factor_yet', 'other_row' => 'no_second_factor_yet'][$factor];
@endphp
<li @class(['k-pane', 'k-phones__one', 'is-off' => !$is_active])>
    <x-k.avatar :name="$admin->name" />
    <div class="k-phones__who">
        <h2 dir="auto">{{ $admin->name }}</h2>
        <p dir="ltr">{{ $admin->email }}</p>
        <x-k.badge :tone="$is_active ? 'success' : 'neutral'">{{ $is_active ? translate('has_access') : ($grant->hasExpired() ? translate('access_has_ended') : translate('has_no_access')) }}</x-k.badge>
    </div>
    <x-k.facts class="k-phones__facts" :items="[
        [translate('markets'), $its === null ? translate('every_market') : implode($comma, array_map(StorefrontChoice::nameOf(...), $its))],
        [translate('keys'), count($keys) . ': ' . implode($comma, array_map(PhoneKeys::nameOf(...), array_slice($keys, 0, 4))) . (count($keys) > 4 ? ' …' : '')],
        [translate('the_last_day'), dateForItsReaders(date: $grant->expires_at, format: 'j F Y') ?: translate('no_end')],
        [translate('second_factor'), sideBySide([translate($factorSays), $factor === 'active' ? translate('recovery_codes_left') . ': ' . $codes_left : null])],
        [translate('phones_signed_in'), $sessions],
    ]" />
    <div class="k-phones__does">
        @if ($state['may_give'])
            @if ($is_active && $factor === 'pending')
                <form method="post" action="{{ route('admin.settings.phone-access.confirm', $admin->id) }}" class="k-phones__code">
                    @csrf
                    <label class="k-field__label" for="phone-code-{{ $admin->id }}">{{ translate('the_six_digits_the_app_shows') }}</label>
                    <span class="k-row">
                        <input id="phone-code-{{ $admin->id }}" name="code" class="form-control k-num" dir="ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required>
                        <x-k.button type="submit" variant="primary" size="sm">{{ translate('confirm') }}</x-k.button>
                    </span>
                </form>
            @endif
            <x-k.button size="sm" icon="edit" :href="route('admin.settings.phone-access.index', ['of' => $admin->id])">{{ $is_active ? translate('change_the_access') : translate('give_access_again') }}</x-k.button>
            @if ($is_active)
                <x-k.button size="sm" icon="key" data-bs-toggle="modal" data-bs-target="#phone-factor-{{ $admin->id }}">{{ $factor === 'none' ? translate('enrol_the_second_factor') : translate('a_new_second_factor') }}</x-k.button>
            @endif
        @endif
        @if ($sessions > 0)
            <form method="post" action="{{ route('admin.settings.phone-access.sign-out', $admin->id) }}">@csrf<x-k.button type="submit" size="sm" icon="power">{{ translate('sign_out_every_phone') }}</x-k.button></form>
        @endif
        @if ($grant->revoked_at === null)
            <x-k.button size="sm" variant="danger" icon="lock" data-bs-toggle="modal" data-bs-target="#phone-withdraw-{{ $admin->id }}">{{ translate('withdraw_the_access') }}</x-k.button>
        @endif
    </div>
</li>

@if ($grant->revoked_at === null)
    <x-k.dialog id="phone-withdraw-{{ $admin->id }}" size="narrow" :title="asked(translate('withdraw_the_access'))" :of="$admin->name" :lead="translate('every_phone_of_this_person_is_signed_out_at_once')">
        <form method="post" action="{{ route('admin.settings.phone-access.withdraw', $admin->id) }}">
            @csrf
            <div class="modal-footer"><x-k.button data-bs-dismiss="modal">{{ translate('cancel') }}</x-k.button><x-k.button type="submit" variant="danger">{{ translate('withdraw_the_access') }}</x-k.button></div>
        </form>
    </x-k.dialog>
@endif
@if ($state['may_give'] && $is_active)
    <x-k.dialog id="phone-factor-{{ $admin->id }}" size="narrow" :title="$factor === 'none' ? translate('enrol_the_second_factor') : translate('a_new_second_factor')" :of="$admin->name"
                :lead="$factor === 'none' ? translate('the_secret_is_shown_once_so_have_the_phone_of_this_person_at_hand') : translate('the_one_that_exists_stops_working_and_every_phone_is_signed_out')">
        <form method="post" action="{{ route('admin.settings.phone-access.enrol', $admin->id) }}">
            @csrf
            <div class="modal-body">
                <x-k.field :label="translate('your_own_password')" for="phone-factor-password-{{ $admin->id }}" required>
                    <input id="phone-factor-password-{{ $admin->id }}" type="password" name="{{ AdminStepUp::PASSWORD_FIELD }}" class="form-control" required autocomplete="off" maxlength="100">
                </x-k.field>
            </div>
            <div class="modal-footer"><x-k.button data-bs-dismiss="modal">{{ translate('cancel') }}</x-k.button><x-k.button type="submit" variant="primary">{{ translate('show_the_secret') }}</x-k.button></div>
        </form>
    </x-k.dialog>
@endif
