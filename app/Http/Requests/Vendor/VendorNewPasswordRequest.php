<?php

namespace App\Http\Requests\Vendor;

use App\Services\Identity\ProofBeforeAWeightyChange;
use Illuminate\Validation\Validator;

/** A new password chosen on the page of the seller's own account. Whoever comes with a link of a forgotten one has no present password to write. */
class VendorNewPasswordRequest extends VendorPasswordRequest
{
    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (app(ProofBeforeAWeightyChange::class)->isMissingForSeller(seller: auth('seller')->user(), request: $this)) {
                $validator->errors()->add(ProofBeforeAWeightyChange::FIELD, app(ProofBeforeAWeightyChange::class)->refusalFor(person: auth('seller')->user()));
            }
        }];
    }
}
