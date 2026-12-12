<?php

namespace App\Services;

use App\Contracts\Repositories\VendorWithdrawMethodInfoRepositoryInterface;
use App\Models\WithdrawalMethod;

class VendorPaymentInformationService
{
    public function __construct(
        private readonly VendorWithdrawMethodInfoRepositoryInterface $vendorWithdrawMethodInfoRepo,
    )
    {
    }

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
     * A shop's first payout method is the one they are paid into: it is marked default and active as soon as it is saved.
     *
     * The vendor panel did this and the seller API did not, so the same shop saving the same details got a usable method through the
     * browser and an UNUSABLE one through the app. Both write paths store `is_active` as the request sends it, and the app's form does
     * not send it, so an app-only shop ended with one method that is neither default nor active -- and the withdraw screen lists only
     * `is_active = 1`, so the shop was shown no way to be paid and nothing said why. Nothing here overrides a later method: it acts
     * only while the shop has exactly one, which is the panel's own rule, in one place now instead of two.
     */
    public function markTheOnlyMethodAsTheDefault(int $sellerId): void
    {
        $methods = $this->vendorWithdrawMethodInfoRepo->getListWhere(filters: ['user_id' => $sellerId], dataLimit: 'all');

        if ($methods->count() !== 1) {
            return;
        }

        $this->vendorWithdrawMethodInfoRepo->updateWhere(params: ['user_id' => $sellerId], data: ['is_default' => 1, 'is_active' => 1]);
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
