<?php

namespace App\Services;

use App\Models\WithdrawalMethod;

class VendorPaymentInformationService
{
    /**
     * A vendor's stored payout details for one withdrawal method.
     *
     * The method is the one `VendorWithdrawalMethod::offeredToVendors()` resolved, so the row names a method the vendor is offered and
     * holds the fields THAT method asks for. The id used to be recorded straight out of the request, unchecked, and the fields were read
     * from whatever row the id happened to find.
     *
     * `method_name` stays the vendor's: the panel asks them to "provide the method name of this payment method" in a text box, and the
     * payout list shows their label beside the platform's own name for the method, so it is a label and not a mirror.
     */
    public function getAddData(object|array $request, WithdrawalMethod $method): array
    {
        return [
            'user_id' => auth('seller')->id(),
            'withdraw_method_id' => $method->id,
            'method_name' => $request['method_name'],
            'is_active' => $request['status'] ?? 0,
            'method_info' => $this->filledFieldsOf(request: $request, method: $method),
        ];
    }

    public function getApiAddData(int $sellerID, object|array $request, WithdrawalMethod $method): array
    {
        return [
            'user_id' => $sellerID,
            'withdraw_method_id' => $method->id,
            'method_name' => $request['method_name'],
            'is_active' => $request['is_active'] ?? 0,
            'method_info' => $this->filledFieldsOf(request: $request, method: $method),
        ];
    }

    /**
     * What the vendor filled in, for the fields THIS method asks for and no others.
     *
     * @return array<string, string>
     */
    private function filledFieldsOf(object|array $request, WithdrawalMethod $method): array
    {
        $filled = [];
        foreach ($method->method_fields ?? [] as $field) {
            $filled[$field['input_name']] = $request['method_info'][$field['input_name']] ?? '';
        }

        return $filled;
    }
}
