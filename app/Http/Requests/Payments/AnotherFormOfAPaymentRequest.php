<?php

namespace App\Http\Requests\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentAttempt;
use App\Services\Fulfillment\Support\ArabicText;
use App\Services\Payments\Engine\Data\ShownToPay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The same payment in another form. A request goes to an address at the customer's bank, and only after they agreed to it. */
class AnotherFormOfAPaymentRequest extends FormRequest
{
    private const AN_ADDRESS = '/^[A-Za-z0-9._\-]{2,64}@[A-Za-z][A-Za-z0-9.\-]{1,62}$/';

    private const A_NUMBER = '/^\+?[0-9]{8,15}$/';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $address = is_string($this->input('address')) ? trim($this->input('address')) : null;
        $this->merge(['address' => $address !== null && $this->goesToANumber() ? (str_starts_with($address, '+') ? '+' : '') . str_replace(' ', '', ArabicText::normalize($address)) : $address]);
    }

    /** A wallet is known by its number, and InstaPay by the address its app gave. */
    private function goesToANumber(): bool
    {
        return PaymentAttempt::query()->whereKey($this->route('attempt'))->first()?->chosenWay()?->kind === PaymentMethodKind::MOBILE_WALLET;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isARequest = Rule::requiredIf($this->input('as') === ShownToPay::REQUEST_SENT);

        return [
            'as' => ['required', Rule::in([ShownToPay::QR, ShownToPay::REQUEST_SENT])],
            'address' => [$isARequest, 'nullable', 'string', 'regex:' . ($this->goesToANumber() ? self::A_NUMBER : self::AN_ADDRESS)],
            'agreed' => [Rule::when($this->input('as') === ShownToPay::REQUEST_SENT, ['accepted'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'address.*' => $this->goesToANumber()
                ? translate('write_the_whole_number_of_your_wallet')
                : translate('write_the_whole_address_as_name_at_instapay_a_telephone_number_alone_is_not_enough'),
            'agreed.accepted' => translate('agree_first_that_we_send_you_the_request'),
        ];
    }
}
