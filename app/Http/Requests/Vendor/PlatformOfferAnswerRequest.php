<?php

namespace App\Http\Requests\Vendor;

use App\Models\DiscountAgreement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlatformOfferAnswerRequest extends FormRequest
{
    /** @return array<string, mixed> also asked by the seller app's own door */
    public static function whatAnAnswerHolds(): array
    {
        return [
            'offer' => ['required', 'string', 'size:64'],
            'decision' => ['required', Rule::in([DiscountAgreement::ACCEPTED, DiscountAgreement::REFUSED])],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::whatAnAnswerHolds();
    }
}
