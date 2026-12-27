<?php

namespace Modules\Blog\app\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Validator;
use Modules\Blog\app\Models\BlogCategory;
use Modules\Blog\app\Traits\BlogLocalePayloadTrait;
use Modules\Blog\app\Traits\BlogResponseHandlerTrait;

/**
 * @property string $about_us
 */
class BlogCategoryUpdateRequest extends FormRequest
{
    use BlogLocalePayloadTrait;
    use BlogResponseHandlerTrait;

    protected $stopOnFirstFailure = true;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $locales = $this->localesToValidate();
        $this->merge([
            'lang' => array_combine($locales, $locales)
        ]);

        $rules = [];
        foreach ($locales as $locale) {
            $rules["name.$locale"] = $locale == 'en' ? 'required|string|max:255' : 'nullable|string|max:255';
        }

        $rules += [
            'name' => 'required|array',
        ];
        return $rules;
    }

    public function messages(): array
    {
        $messages = [
            'name.required' => translate('The_name_field_is_required'),
            'name.string' => translate('The_name_must_be_a_string'),
            'name.max' => translate('The_name_may_not_be_greater_than_255_characters'),
        ];

        foreach ($this->localesToValidate() as $locale) {
            $languageName = $this->getLanguageName(code: $locale);
            if ($locale == 'en') {
                $messages["name.$locale.required"] = $this->messageInLanguage(field: 'name', languageName: $languageName, problem: 'this_field_is_required');
            }
            $messages["name.$locale.string"] = $this->messageInLanguage(field: 'name', languageName: $languageName, problem: 'must_be_text');
            $messages["name.$locale.max"] = $this->messageInLanguage(field: 'name', languageName: $languageName, problem: 'may_not_be_longer_than_255_characters');
        }

        return $messages;
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $name = $this->englishValueOf('name');

                // No name at all is what `name.en => required` is for; probing the table for null would ask the database
                // a question with one answer and then say the wrong thing about it.
                if ($name !== null && BlogCategory::where('name', $name)->where('id', '!=', $this['id'])->exists()) {
                    $validator->errors()->add(
                        'name', translate('The_name_must_be_unique')
                    );
                }
            }
        ];
    }

    /**
     * Handle a passed validation attempt.
     */
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new HttpResponseException(response()->json(['errors' => $this->errorProcessor($validator)]));
    }
}
