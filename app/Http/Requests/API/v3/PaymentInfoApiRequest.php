<?php

namespace App\Http\Requests\API\v3;

use App\Models\WithdrawalMethod;
use App\Services\Marketplace\AccountsPerMarket;
use App\Traits\ResponseHandler;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PaymentInfoApiRequest extends FormRequest
{
    use ResponseHandler;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A shop's payout label has to be unique AMONG ITS OWN, which is the question the vendor panel asks
     * (`PaymentInfoRequest::after()` scopes its check on `user_id`).
     *
     * This asked the whole table, so a shop was refused "Bank" because another vendor had used it -- and told that the name "has already
     * been taken", which is a fact about somebody else's account. One shop still cannot use one label twice.
     *
     * The `id` rule is deliberately NOT scoped to the shop, though the row it names is the shop's. Scoping it moves the refusal for
     * another shop's id out of the controller's `payment_method_not_found` (404) and into this class, which answers 200 with an `errors`
     * body -- and the seller app is built against the 404. The answer an app reads is not changed to narrow a rule that refuses nothing
     * extra: the controller's ownership check is what stops the write, and `SellerApiPayoutOwnershipTest` pins that it answers 404. What
     * is left is that an id belonging to nobody is refused here and an id belonging to another shop there, which tells a caller whether
     * an id exists and nothing more.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $rules = [
            'method_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('vendor_withdraw_method_infos', 'method_name')
                    ->where('user_id', $this['seller']?->id)
                    ->ignore($this->input('id')),
            ],
            'withdraw_method_id' => 'required|exists:withdrawal_methods,id',
        ] + app(AccountsPerMarket::class)->rules(table: AccountsPerMarket::ACCOUNTS);

        if ($this->input('id')) {
            $rules['id'] = 'exists:vendor_withdraw_method_infos,id';
        }
        return $rules;
    }

    public function messages(): array
    {
        return [
            'method_name.required' => translate('The_method_name_field_is_required'),
            'method_name.string' => translate('The_method_name_must_be_a_string'),
            'method_name.max' => translate('The_method_name_must_not_exceed_255_characters'),
            'method_name.unique' => translate('The_method_name_has_already_been_taken'),
            'withdraw_method_id.required' => translate('The_withdraw_method_field_is_required'),
            'withdraw_method_id.exists' => translate('The_selected_withdraw_method_is_invalid'),
            'id.exists' => translate('The_payment_info_id_is_invalid'),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $fields = WithdrawalMethod::where(['id' => $this['withdraw_method_id']])->first();

                if (!$fields) {
                    $validator->errors()->add(
                        'withdraw_method_id', translate('The_selected_withdraw_method_is_invalid')
                    );

                    return;
                }

                foreach ($fields['method_fields'] as $field) {
                    if (isset($field['is_required']) && $field['is_required'] == 1)
                        if (!isset($this['method_info'][$field['input_name']]) || empty($this['method_info'][$field['input_name']])) {
                            $validator->errors()->add(
                                'method_info_' . $field['input_name'], translate('The_' . $field['input_name'] . '_field_is_required')
                            );
                        }
                }

            }
        ];
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        // The app reads 200 as saved. A method the shop may not use is answered as the controller answers one, so nobody is told an account was kept that was not.
        $status = $validator->errors()->has('withdraw_method_id') ? 404 : 200;

        throw new HttpResponseException(response()->json(['errors' => $this->errorProcessor($validator)], $status));
    }
}
