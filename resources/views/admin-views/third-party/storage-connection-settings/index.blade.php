@extends('layouts.admin.app')

@section('title', translate('storage_connection_settings'))

@php
    // Whatever is not the place outside is this server: that is how the pictures themselves are kept.
    $isOutside = $storageConnectionType == 's3';
    $canGoOutside = (bool) $storageConnectionS3Credential;
    $outsideAddress = rtrim((string) ($storageConnectionS3Credential['url'] ?? ''), '/');
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Storage_Connection')">
            <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('admin.system-setup.file-manager.index') }}" target="_blank"><x-k.icon name="image" :size="16" />{{ translate('Gallery') }}</a></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.third-party._third-party-others-menu')

        <section class="k-pane k-night k-vaults" aria-labelledby="k-vaults-name">
            <h2 id="k-vaults-name">{{ translate('where_the_next_picture_is_laid_down') }}</h2>
            <div @class(['k-vault', 'is-open' => ! $isOutside])>
                <form action="{{ route('admin.third-party.storage-connection-settings.update-storage-type') }}" method="post" id="storage-connection-local-form" data-from="storage-connection-type" class="k-vault__door">
                    @csrf
                    <input type="hidden" name="type" value="public">
                    <x-k.step-up id="files-in-public" action="integration_switch" dialog />
                    <input
                           class="k-vault__key custom-modal-plugin"
                           type="radio" aria-labelledby="k-vault-here"
                           name="status" id="storage-connection-local"
                           {{ ! $isOutside ? 'checked' : '' }}
                           value="1"
                           data-modal-id="toggle-status-modal"
                           data-toggle-id="storage-connection-local"
                           data-modal-type="input-change-form"
                           data-modal-form="#storage-connection-local-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/local-storage.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/local-storage.png') }}"
                           data-on-title="{{ translate('do_you_want_to_switch_3rd_party_storage_to_local_storage') }} ?"
                           data-off-title="{{ translate('want_To_Turn_OFF_local_Storage') }}"
                           data-on-message="<p>{{ translate('if_you_switch_this_newly_uploaded_created_files_&_data_will_store_to_local_storage') }}</p>"
                           data-off-message="<p>{{ translate('system_will_store_all_files_and_images_to_3rd_party_storage') }}</p>"
                           data-on-button-text="{{ translate('turn_on') }}"
                           data-off-button-text="{{ translate('turn_off') }}"
                           >
                    @include('admin-views.third-party.storage-connection-settings._vault-door')
                </form>
                <h3 id="k-vault-here">{{ translate('Local_Storage') }}</h3>
                <p class="k-vault__state">{{ ! $isOutside ? translate('new_pictures_are_laid_here') : translate('older_pictures_stay_here') }}</p>
                <p class="k-vault__said">{{ translate('if_enable_this_newly_uploaded/created_files_and_data_will_store_to_local_storage.') }}</p>
                <code dir="ltr">{{ url('/') }}/storage/…</code>
            </div>
            <x-k.scene :name="$canGoOutside ? 'rings_link' : 'rings_apart'" :height="84" />
            <div @class(['k-vault', 'is-open' => $isOutside, 'is-locked' => ! $canGoOutside])>
                <form action="{{ route('admin.third-party.storage-connection-settings.update-storage-type') }}" method="post" id="storage-connection-s3-form" data-from="storage-connection-type" class="k-vault__door">
                    @csrf
                    <input type="hidden" name="type" value="s3">
                    <x-k.step-up id="files-in-s3" action="integration_switch" dialog />
                    <input
                           class="k-vault__key custom-modal-plugin"
                           type="radio" aria-labelledby="k-vault-outside"
                           name="status" id="storage-connection-s3"
                           {{ $isOutside ? 'checked' : '' }}
                           value="1" @disabled(! $canGoOutside)
                           data-modal-id="toggle-status-modal"
                           data-toggle-id="storage-connection-s3"
                           data-modal-type="input-change-form"
                           data-modal-form="#storage-connection-s3-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/3rd-party-storage-image.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/3rd-party-storage-image.png') }}"
                           data-on-title="{{translate('do_you_want_to_switch_local_storage_to_3rd_party_storage').'?'}}"
                           data-off-title="{{translate('want_To_Turn_OFF_3rd_Party_Storage').'?'}}"
                           data-on-message="<p>{{translate('if_you_switch_this_newly_uploaded_created_files_&_data_will_store_to_3rd_party_storage')}}</p>"
                           data-off-message="<p>{{translate('system_will_store_all_files_and_images_to_local_storage')}}</p>"
                           data-on-button-text="{{ translate('turn_on') }}"
                           data-off-button-text="{{ translate('turn_off') }}"
                           >
                    @include('admin-views.third-party.storage-connection-settings._vault-door')
                </form>
                <h3 id="k-vault-outside">{{ translate('3rd_Party_Storage') }}</h3>
                @if ($canGoOutside)
                    <p class="k-vault__state">{{ $isOutside ? translate('new_pictures_are_laid_here') : translate('ready_press_the_wheel_to_open') }}</p>
                @else
                    <p class="k-vault__state is-bad">{{ translate('3rd_party_storage_is_not_set_up_yet_please_configure_it_first_to_ensure_it_works_properly') }}.</p>
                @endif
                <p class="k-vault__said">{{ translate('if_enable_this_newly_uploaded') }} / {{ translate('created_files_and_data_will_store_to_3rd_party_storage') }}.</p>
                @if ($outsideAddress !== '')<code dir="ltr">{{ $outsideAddress }}/…</code>@endif
            </div>
        </section>

        <form action="{{ route('admin.third-party.storage-connection-settings.s3-credential') }}" method="POST" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation" id="get-storage-connection-route" novalidate>
            @csrf
            <div class="k-sheet">
                <x-k.part :title="translate('who_opens_the_vault_outside')" :lead="translate('The_Access_Key_ID_is_a_publicly_accessible_identifier_used_to_authenticate_requests_to_S3.')">
                    <x-slot:beside><a class="k-btn k-btn--ghost k-btn--sm" href="{{ 'https://drive.google.com/file/d/1vlzak2-pBD8zS-tVGRZkAUhlRT_QfRY9/view' }}" target="_blank" rel="noopener">{{ translate('Learn_More') }}</a></x-slot:beside>
                    <x-k.line :label="translate('access_key')" for="key-cred" :hint="translate('your_unique_public_key_used_to_authenticate_s3_requests.')" required>
                        <input type="text" class="form-control" dir="ltr" id="key-cred" name="s3_key" autocomplete="off" data-required-msg="{{translate('s3_key_field_is_required')}}" value="{{ $storageConnectionS3Credential['key'] ?? '' }}" required>
                    </x-k.line>
                    <x-k.line :label="translate('secret_access_key')" for="key-secret-cred" :hint="translate('the_private_key_paired_with_your_access_key_for_secure_authentication.')" required>
                        <div class="input-group" dir="ltr">
                            <input type="password" class="form-control" id="key-secret-cred" name="s3_secret" autocomplete="off" data-required-msg="{{translate('secret_key_field_is_required')}}" value="{{ app(\App\Services\Settings\MaskedCredentials::class)->shown(key: 'secret', value: $storageConnectionS3Credential['secret'] ?? '') }}" required>
                            <div class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                        </div>
                    </x-k.line>
                </x-k.part>
                <x-k.part :title="translate('where_the_vault_outside_stands')" :lead="translate('a_picture_is_reached_by_this_address_and_its_own_name')">
                    <x-k.line :label="translate('region')" for="key-region" :hint="translate('the_aws_region_where_your_s3_bucket_is_hosted.')" required>
                        <input type="text" class="form-control" dir="ltr" id="key-region" name="s3_region" autocomplete="off" data-required-msg="{{translate('region_key_field_is_required')}}" value="{{ $storageConnectionS3Credential['region'] ?? '' }}" required>
                    </x-k.line>
                    <x-k.line :label="translate('bucket')" for="key-bucket" :hint="translate('the_name_of_the_s3_bucket_where_your_files_will_be_stored.')" required>
                        <input type="text" class="form-control" dir="ltr" id="key-bucket" name="s3_bucket" autocomplete="off" data-required-msg="{{translate('bucket_key_field_is_required')}}" value="{{ $storageConnectionS3Credential['bucket'] ?? '' }}" required>
                    </x-k.line>
                    <x-k.line :label="translate('URL')" for="key-url" :hint="translate('the_base_url_used_to_access_your_s3_bucket.')" required>
                        <input type="text" class="form-control" dir="ltr" id="key-url" name="s3_url" autocomplete="off" data-required-msg="{{translate('url_field_is_required')}}" value="{{ $storageConnectionS3Credential['url'] ?? '' }}" required>
                    </x-k.line>
                    <x-k.line :label="translate('endpoint')" for="key-endpoint" :hint="translate('the_custom_endpoint_for_your_s3-compatible_storage_(optional_for_aws_s3).')">
                        <input type="text" class="form-control" dir="ltr" id="key-endpoint" name="s3_endpoint" autocomplete="off" value="{{ $storageConnectionS3Credential['endpoint'] ?? '' }}">
                    </x-k.line>
                </x-k.part>
                <x-k.step-up id="storage-keys" action="credential_change" />
                <x-k.save :said="translate('please_ensure_your_s3_credentials_are_valid.')">
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="button" data-message="{{ translate('please_ensure_your_s3_credentials_are_valid.') }}" class="k-btn k-btn--primary {{config('app.mode')!= 'demo'? 'form-submit' : 'call-demo-alert'}}" data-form-id="get-storage-connection-route">{{ translate('Save_information') }}</button>
                </x-k.save>
            </div>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._3rd-party-storage-connection-setup")
@endsection
