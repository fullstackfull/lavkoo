<?php

namespace App\Http\Requests\Admin;

use App\Services\BusinessPageService;
use Illuminate\Foundation\Http\FormRequest;

class BusinessPageAddRequest extends FormRequest
{
    protected $stopOnFirstFailure = false;

    public function authorize(): bool
    {
        return true;
    }

    /** The form asks for a title only, so two titles that make one address were both taken. */
    protected function prepareForValidation(): void
    {
        if (is_string($this['title'])) {
            $this->merge(['slug' => app(BusinessPageService::class)->getPageSlug(title: $this['title'])]);
        }
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|unique:business_pages,title',
            'description' => 'required|string',
            'slug' => 'string|unique:business_pages,slug',
            'banner' => getRulesStringForImageValidation(
                rules: ['nullable', 'image'],
                skipMimes: ['.svg'],
                maxSize: getFileUploadMaxSize(unit: 'kb'),
                isDisallowed: true
            ),
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => translate('title_is_required'),
            'description.required' => translate('Description_is_required'),
            'slug.unique' => translate('slug_must_be_unique'),
            'banner.mimes' => translate('banner_image_type_must_be') . getFileUploadFormats(skip: '.svg'),
            'banner.max' => translate('banner_image_max_size_is_') . getFileUploadMaxSize() . 'MB',
        ];
    }

}
