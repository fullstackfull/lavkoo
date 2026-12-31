<?php

namespace App\Http\Requests\Admin\Profiles;

use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\SocialNetworks;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the panel may write about a person or a shop. A shop lends its own name, so only a person has to be given one. */
class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array|string> */
    public function rules(): array
    {
        $profile = $this->profile();
        $hasShop = $profile ? $profile->shop_id !== null : $this->filled('shop_id');

        return [
            'type_id' => ['required', 'integer', Rule::exists('profile_types', 'id')],
            'words' => ['array'],
            'gender' => ['nullable', Rule::in(['f', 'm'])],
            'slug' => ['nullable', 'string', 'max:60'],
        ] + self::rulesOfTheWords(isNamed: !$hasShop) + ($profile === null ? [
            'shop_id' => ['nullable', 'integer', Rule::exists('shops', 'id'), Rule::unique('public_profiles', 'shop_id')],
        ] : [
            'other_types' => ['array'],
            'other_types.*' => ['integer', Rule::exists('profile_types', 'id')],
            'status' => ['required', Rule::in(PublicProfile::STATUSES)],
            'sort' => ['nullable', 'integer', 'min:-9999', 'max:9999'],
            'video_url' => ['nullable', 'url:https', 'max:255'],
            'visible_from' => ['nullable', 'date'],
            'visible_until' => ['nullable', 'date', 'after:visible_from'],
            'on_web' => ['boolean'], 'on_app' => ['boolean'], 'is_featured' => ['boolean'], 'is_verified' => ['boolean'],
        ] + self::rulesOfThePictures() + self::rulesForSearchEngines() + SocialNetworks::rules());
    }

    /** @return array<string, list<string>> */
    public static function rulesOfTheWords(bool $isNamed): array
    {
        return [
            'words.*.name' => ['nullable', 'string', 'max:120'],
            'words.' . ProfileForm::languages()[0] . '.name' => [$isNamed ? 'required' : 'nullable', 'string', 'max:120'],
            'words.*.headline' => ['nullable', 'string', 'max:160'],
            'words.*.about' => ['nullable', 'string', 'max:3000'],
        ];
    }

    /** @return array<string, list<string>> */
    public static function rulesOfThePictures(): array
    {
        $picture = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . getFileUploadMaxSize(unit: 'kb')];

        return ['avatar' => $picture, 'cover' => $picture, 'without_avatar' => ['boolean'], 'without_cover' => ['boolean']];
    }

    /** @return array<string, list<string>> */
    private static function rulesForSearchEngines(): array
    {
        return ['words.*.search_title' => ['nullable', 'string', 'max:120'], 'words.*.search_text' => ['nullable', 'string', 'max:320'],
            ProfileForm::SEARCH_PICTURE => self::rulesOfThePictures()['cover'], 'without_' . ProfileForm::SEARCH_PICTURE => ['boolean']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'words.*.name.required' => translate('write_a_name_or_choose_a_shop'),
            'shop_id.unique' => translate('this_shop_has_a_profile_already'),
            'visible_until.after' => translate('the_last_day_comes_after_the_first'),
        ];
    }

    private function profile(): ?PublicProfile
    {
        $profile = $this->route('profile');

        return $profile instanceof PublicProfile ? $profile : null;
    }
}
