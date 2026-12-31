<?php

namespace App\Http\Requests\Admin;

use App\Services\Notification\WhereABroadcastLeads;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class NotificationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'required',
            'description' => 'required',
            'image' => getRulesStringForImageValidation(
                rules: ['nullable','image'],
                skipMimes: ['.svg','.gif'],
                maxSize: getFileUploadMaxSize(unit: 'kb'),
                isDisallowed: false
            ),
            // The markets this broadcast is for (I1-04). Nothing chosen means every market, which is what a broadcast has always been.
            // Which codes are ACCEPTED is BroadcastMarkets' answer and not a rule here, because it depends on the signed-in employee's
            // country scope: a rule that listed the six markets would let a Kuwaiti employee name the Emirates and be refused later,
            // which is a worse screen than one that never offered it.
            'storefront_countries' => 'nullable|array',
            'storefront_countries.*' => 'string|regex:/^[A-Za-z]{2}$/',
            'leads_to' => ['nullable', Rule::in(WhereABroadcastLeads::KINDS)],
            'leads_to_one' => 'nullable|array',
            'leads_to_one.*' => 'nullable|string|max:500',
        ];
    }

    /** A kind without the one that is meant would send everybody nowhere. @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $kind = $this->input('leads_to') ?? 'none';
            if ($validator->errors()->isEmpty() && $kind !== 'none'
                && app(WhereABroadcastLeads::class)->addressOf(kind: $kind, chosen: (array) $this->input('leads_to_one', [])) === null) {
                $validator->errors()->add('leads_to', translate('choose_the_page_the_message_opens'));
            }
        }];
    }

    /**
     * @return array[title.required: string]
     */
    public function messages(): array
    {
        return [
            'title.required' => translate('title_is_required'),
            'description.required' => translate('Description_is_required'),
            'image.mimes' => translate('only_allowed_').getFileUploadFormats(skip: '.svg,.gif', asMessage: true),
            'image.max' => translate('The_image_may_not_be_greater_than_'). getFileUploadMaxSize() . "MB",
        ];
    }
}
