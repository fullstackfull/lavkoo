{{-- A guest may keep what was typed above as an account: one tick, and only then two fields. --}}
<div class="lk-guest-account">
    <label class="lk-choice is-many">
        <input type="checkbox" id="is_check_create_account" name="is_check_create_account" value="1"><span class="lk-choice__mark" aria-hidden="true"></span>
        <span class="lk-choice__said"><span class="lk-choice__title">{{ translate('Create_an_account_with_the_above_info') }}</span><span class="lk-choice__text">{{ translate('next_time_your_address_and_your_orders_are_waiting') }}</span></span>
    </label>
    <div class="is_check_create_account_password_group" hidden>
        <div class="lk-pairs">
            <x-lk.field :label="translate('new_Password')" for="customer_password" icon="lock" :needed="true">
                <input name="customer_password" type="password" id="customer_password" autocomplete="new-password" required>
                <button type="button" class="lk-see" data-lk-see="customer_password" aria-pressed="false">{{ translate('show_password') }}</button>
            </x-lk.field>
            <x-lk.field :label="translate('confirm_Password')" for="customer_confirm_password" icon="lock" :needed="true">
                <input name="customer_confirm_password" type="password" id="customer_confirm_password" autocomplete="new-password" required>
                <button type="button" class="lk-see" data-lk-see="customer_confirm_password" aria-pressed="false">{{ translate('show_password') }}</button>
            </x-lk.field>
        </div>
        @include('web-views.partials._marketing-consent-boxes')
    </div>
</div>
