@php
    $data_smtp = getWebConfig(name: 'mail_config');
    $data_smtp = is_array($data_smtp) ? $data_smtp + array_fill_keys(['status', 'name', 'host', 'driver', 'port', 'username', 'email_id', 'encryption', 'password'], '') : $data_smtp;
    $data_sendgrid = getWebConfig(name: 'mail_config_sendgrid');
    $data_sendgrid = is_array($data_sendgrid) ? $data_sendgrid + array_fill_keys(['status', 'name', 'host', 'driver', 'port', 'username', 'email_id', 'encryption', 'password'], '') : $data_sendgrid;
    $carrier = match (true) { ($data_smtp['status'] ?? 0) == 1 => 'SMTP', ($data_sendgrid['status'] ?? 0) == 1 => 'SendGrid', default => null };
    $shown = config('app.mode') == 'demo' ? [] : ($carrier === 'SendGrid' ? $data_sendgrid : $data_smtp);
@endphp

@extends('layouts.admin.app')

@section('title', translate('mail_configuration'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('mail_configuration')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="modal" data-bs-target="#send-mail-confirmation-modal"><x-k.icon name="send" :size="16" />{{translate('send_test_mail')}}</button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.third-party._third-party-others-menu')

        <div data-k-bench>
            @include('admin-views.third-party.mail._envelope')
            {{-- The one that carries the letters stands first: the envelope asks the first form when no form is open. --}}
            <div class="k-posts">
                @if ($carrier === 'SendGrid')
                    @include('admin-views.third-party.mail._sendgrid')
                    @include('admin-views.third-party.mail._smtp')
                @else
                    @include('admin-views.third-party.mail._smtp')
                    @include('admin-views.third-party.mail._sendgrid')
                @endif
            </div>
        </div>

        @include('admin-views.third-party._who-sends-in-each-market')
    </div>

    @include('admin-views.third-party.mail._how-it-is-set-up')

    <x-k.dialog id="send-mail-confirmation-modal" size="narrow" :title="translate('send_test_mail')" :lead="translate('insert_a_valid_email_addresser_to_get_mail')" scene="gift">
        <div class="k-trial modal-body">
            <x-k.field :label="translate('type_mail_address')" for="test-email" :hint="translate('the_answer_is_stamped_on_the_envelope')" required>
                <input type="email" id="test-email" dir="ltr" class="form-control" placeholder="{{translate('ex').': '.translate('example@example.com')}}">
            </x-k.field>
            <button type="button" id="test-mail-send" class="k-btn k-btn--primary k-btn--block">{{translate('send_mail')}}</button>
        </div>
    </x-k.dialog>
    <span id="get-send-mail-route-text" data-action="{{route('admin.third-party.mail.send')}}"
          data-error-text="{{translate("email_configuration_error").'!!'}}"
          data-success-text="{{translate("email_configured_perfectly")}}"
          data-info-text="{{translate("email_status_is_not_active").'!'}}"
          data-invalid-text="{{translate("invalid_email_address").'!'}}">
    </span>
    @include("layouts.admin.partials.offcanvas._3rd-party-mail-setup")
@endsection

@push('script')
     <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/mail.js')}}"></script>
@endpush
