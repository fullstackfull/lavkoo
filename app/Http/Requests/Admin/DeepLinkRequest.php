<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class DeepLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => 'nullable|in:app_deep_link',

            // ANDROID
            'android_package_name' => [
                'nullable',
                'string',
                'max:255',
                'required_with:android_sha256_fingerprint,playstore_redirect_url',
            ],

            'android_sha256_fingerprint' => [
                'nullable',
                'string',
                'max:255',
                'required_with:android_package_name,playstore_redirect_url',
            ],

            'playstore_redirect_url' => [
                'nullable',
                'string',
                'max:255',
                'required_with:android_package_name,android_sha256_fingerprint',
            ],

            // IOS
            'ios_bundle_id' => [
                'nullable',
                'string',
                'max:255',
                'required_with:ios_team_id,app_store_redirect_url',
            ],

            'ios_team_id' => [
                'nullable',
                'string',
                'max:255',
                'required_with:ios_bundle_id,app_store_redirect_url',
            ],

            'app_store_redirect_url' => [
                'nullable',
                'string',
                'max:255',
                'required_with:ios_bundle_id,ios_team_id',
            ],

            'ios_opens_every_page' => 'nullable|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'android_package_name.required_with' => translate('name_of_the_package') . ': ' . translate('All_Android_fields_must_be_filled_if_one_is_provided.'),
            'android_sha256_fingerprint.required_with' => translate('fingerprint_of_its_signature_sha256') . ': ' . translate('All_Android_fields_must_be_filled_if_one_is_provided.'),
            'playstore_redirect_url.required_with' => translate('its_page_in_the_store') . ': ' . translate('All_Android_fields_must_be_filled_if_one_is_provided.'),

            'ios_bundle_id.required_with' => translate('bundle_id') . ': ' . translate('All_iOS_fields_must_be_filled_if_one_is_provided.'),
            'ios_team_id.required_with' => translate('team_id_at_Apple') . ': ' . translate('All_iOS_fields_must_be_filled_if_one_is_provided.'),
            'app_store_redirect_url.required_with' => translate('its_page_in_the_store') . ': ' . translate('All_iOS_fields_must_be_filled_if_one_is_provided.'),
        ];
    }
}
