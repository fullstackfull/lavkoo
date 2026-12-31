@extends('layouts.admin.app')

@section('title', translate('links_that_open_the_app'))

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('links_that_open_the_app')" :subtitle="translate('if_the_app_is_not_installed_users_will_be_redirected_to_the_respective_app_store')" />
        @include('admin-views.system-setup.system-settings-inline-menu')

        @if ($publishedIsStale)
            <div class="k-told k-told--bad">
                <x-k.icon name="alert" :size="22" />
                <p><b>{{ translate('the_phones_still_read_an_older_list') }}</b>{{ translate('save_this_page_once_and_the_list_is_written_anew_or_let_the_technician_run') }}
                    <button type="button" class="k-taken" data-k-copy="php artisan deeplinks:publish" data-k-copied="{{ translate('copied') }}" aria-label="{{ translate('copy') }}: php artisan deeplinks:publish"><code dir="ltr">php artisan deeplinks:publish</code><x-k.icon name="copy" :size="15" /></button></p>
            </div>
        @elseif (!$published['exists'])
            <div class="k-told">
                <x-k.icon name="link" :size="22" />
                <p><b>{{ translate('no_link_opens_the_app_yet') }}</b>{{ translate('nothing_has_been_published_yet_save_this_form_to_write_the_association_files') }}</p>
            </div>
        @endif

        <form action="{{ route('admin.system-setup.app-deep-link-store') }}" method="post" novalidate="novalidate"
              class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
            @csrf
            <input type="hidden" name="type" value="app_deep_link">
            <x-k.bench>
                <div class="k-pane k-sheet">
                    <x-k.part title="Android" :lead="translate('three_answers_your_app_team_or_the_store_gives_you')">
                        <div class="k-fields k-part__fields">
                            <x-k.field class="form-group" :label="translate('name_of_the_package')" for="android_package_name" required>
                                <input type="text" class="form-control" dir="ltr" id="android_package_name" name="android_package_name" placeholder="com.example.app" value="{{ showDemoModeInputValue(value: $deeplink['android_package_name'] ?? '') }}" data-required-msg="{{ translate('android_package_name_is_required') }}" required>
                            </x-k.field>
                            <x-k.field class="form-group" :label="translate('its_page_in_the_store')" for="playstore_redirect_url" :hint="translate('for_who_does_not_have_the_app_yet')" required>
                                <input type="text" class="form-control" dir="ltr" id="playstore_redirect_url" name="playstore_redirect_url" placeholder="https://play.google.com/store/apps/details?id=com.example.app" value="{{ showDemoModeInputValue(value: $deeplink['playstore_redirect_url'] ?? '') }}" data-required-msg="{{ translate('write_the_address_of_the_app_in_the_store') }}" required>
                            </x-k.field>
                            <x-k.field class="form-group is-whole" :label="translate('fingerprint_of_its_signature_sha256')" for="android_sha256_fingerprint" :hint="translate('it_proves_to_the_phone_that_the_app_is_yours')" required>
                                <input type="text" class="form-control" dir="ltr" id="android_sha256_fingerprint" name="android_sha256_fingerprint" placeholder="AA:BB:CC:DD:EE:FF:11:22:33:44:55:66:77:88:99:AA" value="{{ showDemoModeInputValue(value: $deeplink['android_sha256_fingerprint'] ?? '') }}" data-required-msg="{{ translate('android_sha256_fingerprint_is_required') }}" required>
                            </x-k.field>
                        </div>
                    </x-k.part>
                    <x-k.part title="iPhone">
                        <div class="k-fields k-part__fields">
                            <x-k.field class="form-group" :label="translate('bundle_id')" for="ios_bundle_id" required>
                                <input type="text" class="form-control" dir="ltr" id="ios_bundle_id" name="ios_bundle_id" placeholder="com.example.iosapp" value="{{ showDemoModeInputValue(value: $deeplink['ios_bundle_id'] ?? '') }}" data-required-msg="{{ translate('ios_bundle_id_is_required') }}" required>
                            </x-k.field>
                            <x-k.field class="form-group" :label="translate('team_id_at_Apple')" for="ios_team_id" required>
                                <input type="text" class="form-control" dir="ltr" id="ios_team_id" name="ios_team_id" placeholder="ABCDE12345" value="{{ showDemoModeInputValue(value: $deeplink['ios_team_id'] ?? '') }}" data-required-msg="{{ translate('ios_team_id_is_required') }}" required>
                            </x-k.field>
                            <x-k.field class="form-group is-whole" :label="translate('its_page_in_the_store')" for="app_store_redirect_url" :hint="translate('for_who_does_not_have_the_app_yet')" required>
                                <input type="text" class="form-control" dir="ltr" id="app_store_redirect_url" name="app_store_redirect_url" placeholder="https://apps.apple.com/app/id1234567890" value="{{ showDemoModeInputValue(value: $deeplink['app_store_redirect_url'] ?? '') }}" data-required-msg="{{ translate('write_the_address_of_the_app_in_the_store') }}" required>
                            </x-k.field>
                            <label class="k-yesno is-whole"><span><b>{{ translate('every_page_opens_in_the_iphone_app') }}</b><small>{{ translate('turn_it_on_once_customers_have_the_version_of_the_app_that_knows_these_pages') }}</small></span><input type="checkbox" class="k-switch" name="ios_opens_every_page" value="1" @checked($deeplink['ios_opens_every_page'] ?? false)></label>
                        </div>
                    </x-k.part>
                    <x-k.save>
                        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                        <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('save') }}</button>
                    </x-k.save>
                </div>
                <x-slot:side>
                    <x-k.look :title="translate('what_a_tap_on_a_link_does')">
                        <div class="k-tapped" aria-hidden="true">
                            <span class="k-tapped__said"><x-k.scene name="lipstick_chart" :height="54" />{{ translate('look_what_i_found') }}<bdi dir="ltr">{{ parse_url(config('app.url'), PHP_URL_HOST) }}/product/…</bdi></span>
                            @foreach (['Android' => 'android_package_name android_sha256_fingerprint', 'iPhone' => 'ios_bundle_id ios_team_id'] as $phone => $needs)
                                @php [$first, $second] = explode(' ', $needs); @endphp
                                <div class="k-tapped__way">
                                    <b>{{ $phone }}</b>
                                    <span class="is-app" data-k-when="{{ $needs }}"><img src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}" width="26" alt="">{{ translate('opens_in_the_app') }}</span>
                                    <span data-k-when="!{{ $first }}"><x-k.icon name="browser" :size="20" />{{ translate('opens_in_the_browser') }}</span>
                                    <span data-k-when="{{ $first }} !{{ $second }}"><x-k.icon name="browser" :size="20" />{{ translate('opens_in_the_browser') }}</span>
                                </div>
                            @endforeach
                        </div>
                    </x-k.look>
                </x-slot:side>
            </x-k.bench>
        </form>

        @include('admin-views.system-setup.partials._links-that-open-the-app')
    </div>
    @include("layouts.admin.partials.offcanvas._app-deep-link-setting")
@endsection
