<x-lk.field :label="translate('password')" for="si-password" icon="lock">
    <input class="auth-password-input" name="password" type="password" id="si-password" placeholder="{{ translate('enter_password') }}" autocomplete="current-password" required>
    <x-lk.eye />
</x-lk.field>
