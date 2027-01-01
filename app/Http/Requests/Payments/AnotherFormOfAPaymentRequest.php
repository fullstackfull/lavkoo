<?php

namespace App\Http\Requests\Payments;

use App\Services\Payments\Engine\Data\ShownToPay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The same payment in another form. A request goes to an address at the customer's bank, and only after they agreed to it. */
class AnotherFormOfAPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['address' => is_string($this->input('address')) ? trim($this->input('address')) : null]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isARequest = Rule::requiredIf($this->input('as') === ShownToPay::REQUEST_SENT);

        return [
            'as' => ['required', Rule::in([ShownToPay::QR, ShownToPay::REQUEST_SENT])],
            'address' => [$isARequest, 'nullable', 'string', 'regex:/^[A-Za-z0-9._\-]{2,64}@[A-Za-z][A-Za-z0-9.\-]{1,62}$/'],
            'agreed' => [Rule::when($this->input('as') === ShownToPay::REQUEST_SENT, ['accepted'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'address.*' => translate('write_the_whole_address_as_name_at_instapay_a_telephone_number_alone_is_not_enough'),
            'agreed.accepted' => translate('agree_first_that_we_send_you_the_request'),
        ];
    }
}
