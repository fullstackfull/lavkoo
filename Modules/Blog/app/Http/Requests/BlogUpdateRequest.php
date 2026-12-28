<?php

namespace Modules\Blog\app\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Validator;
use Modules\Blog\app\Traits\BlogLocalePayloadTrait;
use Modules\Blog\app\Traits\BlogResponseHandlerTrait;

/**
 * @property string $about_us
 */
class BlogUpdateRequest extends FormRequest
{
    use BlogLocalePayloadTrait;
    use BlogResponseHandlerTrait;

    protected $stopOnFirstFailure = false;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        if ($this->throwsTheDraftAway()) {
            return [];
        }

        $rules = [
            'title' => 'required|array',
            'description' => 'required|array',
            'image' => 'mimes:jpeg,jpg,png,gif,webp|max:10000',
            'writer' => 'nullable|string|max:255',
            'category_id' => 'nullable|integer|exists:blog_categories,id',
            'publish_date' => 'nullable|date',
        ];
        return $rules;
    }

    public function messages(): array
    {
        $messages = [
            'title.required' => translate('The_title_field_is_required'),
            'title.string' => translate('The_title_must_be_a_string'),
            'title.max' => translate('The_title_may_not_be_greater_than_255_characters'),
            'description.required' => translate('The_description_field_is_required'),
            'description.array' => translate('The_description_must_be_an_array'),
            'image.mimes' => translate('The_image_must_be_a_file_of_type_jpeg,jpg,png,gif,webp'),
            'image.max' => translate('The_image_may_not_be_greater_than_10000_kilobytes'),
            'writer.string' => translate('The_writer_must_be_a_string'),
            'writer.max' => translate('The_writer_may_not_be_greater_than_255_characters'),
            'category_id.integer' => translate('The_category_id_must_be_an_integer'),
            'category_id.exists' => translate('The_selected_category_id_is_invalid'),
            'publish_date.date' => translate('The_publish_date_is_not_a_valid_date'),
        ];

        foreach ($this->localesToValidate() as $locale) {
            $languageName = $this->getLanguageName(code: $locale);
            if ($locale == 'en') {
                $messages["title.$locale.required"] = $this->messageInLanguage(field: 'title', languageName: $languageName, problem: 'this_field_is_required');
                $messages["description.$locale.required"] = $this->messageInLanguage(field: 'description', languageName: $languageName, problem: 'this_field_is_required');
            }
            $messages["title.$locale.string"] = $this->messageInLanguage(field: 'title', languageName: $languageName, problem: 'must_be_text');
            $messages["title.$locale.max"] = $this->messageInLanguage(field: 'title', languageName: $languageName, problem: 'may_not_be_longer_than_255_characters');
            $messages["description.$locale.string"] = $this->messageInLanguage(field: 'description', languageName: $languageName, problem: 'must_be_text');
        }
        return $messages;
    }

    public function after(): array {
        return [
            function (Validator $validator) {
                if ($this->throwsTheDraftAway()) {
                    return;
                }

                $description = $this->input('description');

                if (is_array($description)) {
                    $first = reset($description);
                    $cleanedDescription = is_string($first) ? trim(strip_tags($first)) : null;
                } else {
                    $cleanedDescription = is_string($description) ? trim(strip_tags($description)) : null;
                }
                if (is_null($this->englishValueOf('title'))) {
                    $validator->errors()->add(
                        'title', translate('title_field_is_required') . '!'
                    );
                }
                if (empty($cleanedDescription)) {
                    $validator->errors()->add(
                        'description',
                        translate('Description_is_required') . '!'
                    );
                }
            }
        ];
    }

    /** A draft that is thrown away need not be complete: nothing of what lies on the sheet is kept. */
    private function throwsTheDraftAway(): bool
    {
        return $this->input('clear_draft') == 1;
    }

    /**
     * Handle a passed validation attempt.
     */
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new HttpResponseException(response()->json(['errors' => $this->errorProcessor($validator)]));
    }
}
