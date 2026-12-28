<x-lk.field :label="translate('email_or_phone')" for="si-email" icon="user">
    <input class="auth-email-input" type="text" name="user_identity" id="si-email" value="{{ old('user_identity') }}" placeholder="{{ translate('enter_email_or_phone') }}" autocomplete="username" autocapitalize="off" spellcheck="false" required>
</x-lk.field>
