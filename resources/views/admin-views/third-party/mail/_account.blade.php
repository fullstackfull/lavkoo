{{-- What a mail server has to know: first who the letter is from, for that is what a customer reads, then how the server is reached. --}}
@php $isDemo = config('app.mode') == 'demo'; @endphp
<fieldset class="k-post__part">
    <legend>{{ translate('what_the_customer_reads') }}</legend>
    <div class="k-fields">
        <x-k.field :label="translate('mailer_name')" :for="$of . '-name'" required>
            <input type="text" id="{{ $of }}-name" dir="auto" placeholder="{{translate('ex')}}: LAVKOO" class="form-control" name="name"
                   data-required-msg="{{translate('mailer_name_field_is_required')}}" value="{{ $isDemo ? '' : $account['name'] }}" required>
        </x-k.field>
        <x-k.field :label="translate('email_ID')" :for="$of . '-email'" required>
            <input type="text" id="{{ $of }}-email" dir="ltr" placeholder="{{translate('ex')}}: {{translate('example@example.com')}}" class="form-control" name="email"
                   data-required-msg="{{translate('email_field_is_required')}}" value="{{ $isDemo ? '' : $account['email_id'] }}" required>
        </x-k.field>
    </div>
</fieldset>
<fieldset class="k-post__part">
    <legend>{{ translate('how_the_server_is_reached') }}</legend>
    <div class="k-fields" style="--k-field: 240px">
        <x-k.field :label="translate('host')" :for="$of . '-host'" :hint="translate('enter_the_name_of_the_host_of_your_mailing_service')" required>
            <input type="text" id="{{ $of }}-host" dir="ltr" class="form-control" name="host" placeholder="{{translate('ex')}}: {{translate('smtp.mailtrap.io')}}"
                   data-required-msg="{{translate('host_field_is_required')}}" value="{{ $isDemo ? '' : $account['host'] }}" required>
        </x-k.field>
        <x-k.field :label="translate('port')" :for="$of . '-port'" required>
            <input type="text" id="{{ $of }}-port" dir="ltr" inputmode="numeric" class="form-control" name="port" placeholder="{{translate('ex')}}: 587"
                   data-required-msg="{{translate('port_field_is_required')}}" value="{{ $isDemo ? '' : $account['port'] }}" required>
        </x-k.field>
        <x-k.field :label="translate('encryption')" :for="$of . '-encryption'">
            <input type="text" id="{{ $of }}-encryption" dir="ltr" placeholder="{{translate('ex')}}: {{translate('tls')}}" class="form-control" name="encryption"
                   data-required-msg="{{translate('encryption_field_is_required')}}" value="{{ $isDemo ? '' : $account['encryption'] }}" required>
        </x-k.field>
        <x-k.field :label="translate('driver')" :for="$of . '-driver'" required>
            <input type="text" id="{{ $of }}-driver" dir="ltr" class="form-control" name="driver" placeholder="{{translate('ex')}}: {{translate('smtp')}}"
                   data-required-msg="{{translate('driver_field_is_required')}}" value="{{ $isDemo ? '' : $account['driver'] }}" required>
        </x-k.field>
        <x-k.field :label="translate('username')" :for="$of . '-username'" required>
            <input type="text" id="{{ $of }}-username" dir="ltr" autocomplete="off" class="form-control" name="username"
                   data-required-msg="{{translate('username_field_is_required')}}" value="{{ $isDemo ? '' : $account['username'] }}" required>
        </x-k.field>
        <x-k.field :label="translate('password')" :for="$passwordId">
            <div class="input-group" dir="ltr">
                <input type="password" class="form-control" dir="ltr" value="{{ $isDemo ? '' : app(\App\Services\Settings\MaskedCredentials::class)->shown(key: 'password', value: $account['password']) }}" name="password" id="{{ $passwordId }}" autocomplete="off"
                       data-required-msg="{{translate('password_field_is_required')}}" required>
                <div class="input-group-append changePassTarget">
                    <a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a>
                </div>
            </div>
        </x-k.field>
    </div>
</fieldset>
