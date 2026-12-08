<?php

namespace App\Http\Requests\API\v3;

use App\Http\Requests\Request;
use App\Traits\ResponseHandler;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The decision a seller posts on one of their delivery men's withdrawal requests.
 *
 * 1 approves and 2 denies, which is what the `approved` column means (0 is still pending). Without the bound, anything the app sent that
 * was not 1 took the DENIAL branch -- releasing the reservation and writing that value as the request's status -- so a posted 0 left the
 * row pending and released the reservation again on every repeat.
 *
 * The note is optional here, unlike the admin and vendor screens: the seller app's dialog does not require one, and the money gate is the
 * decision, not the note.
 */
class DeliveryManWithdrawDecisionRequest extends Request
{
    use ResponseHandler;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => 'required',
            'approved' => 'required|in:1,2',
            'note' => 'nullable|string',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json(['errors' => $this->errorProcessor($validator)], 403));
    }
}
