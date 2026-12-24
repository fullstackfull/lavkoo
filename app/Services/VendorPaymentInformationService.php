<?php

namespace App\Services;

use App\Contracts\Repositories\VendorWithdrawMethodInfoRepositoryInterface;
use App\Models\VendorWithdrawMethodInfo;
use App\Models\WithdrawalMethod;
use App\Services\Marketplace\AccountsPerMarket;
use App\Services\Marketplace\PayoutDestinations;
use Closure;
use Illuminate\Http\Request;

class VendorPaymentInformationService
{
    public function __construct(
        private readonly VendorWithdrawMethodInfoRepositoryInterface $vendorWithdrawMethodInfoRepo,
        private readonly AccountsPerMarket                           $accounts,
        private readonly PayoutDestinations                          $destinations,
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
    public function markTheOnlyMethodAsTheDefault(int $sellerId, ?string $country = null): void
    {
        $methods = $this->vendorWithdrawMethodInfoRepo->getListWhere(filters: ['user_id' => $sellerId], dataLimit: 'all');

        if ($this->tellsMarketsApart()) {
            $methods = $methods->filter(static fn (VendorWithdrawMethodInfo $method): bool => $method->country === $country);
        }

        if ($methods->count() !== 1) {
            return;
        }

        $this->vendorWithdrawMethodInfoRepo->updateWhere(params: $this->accountsOfOneMarket(sellerId: $sellerId, country: $country), data: ['is_default' => 1, 'is_active' => 1]);
    }

    /**
     * Save a new account of the shop.
     *
     * @param array<string, mixed> $data as {@see getAddData()} and {@see getApiAddData()} answer it
     */
    public function add(array $data, Request $request): void
    {
        $sellerId = (int) $data['user_id'];
        $market = $this->accounts->attributesFrom(request: $request, table: AccountsPerMarket::ACCOUNTS);

        $this->change(sellerId: $sellerId, request: $request, change: function () use ($data, $market, $sellerId): void {
            $this->vendorWithdrawMethodInfoRepo->add(data: $data + $market);
            $this->markTheOnlyMethodAsTheDefault(sellerId: $sellerId, country: $market[AccountsPerMarket::COLUMN] ?? null);
        });
    }

    /**
     * Change an account of the shop. One that is moved to another market is not the account in use there until somebody says so, or until it is the only one.
     *
     * @param array<string, mixed> $data
     */
    public function update(VendorWithdrawMethodInfo $account, array $data, Request $request): void
    {
        $sellerId = (int) $data['user_id'];
        $market = $this->accounts->attributesFrom(request: $request, table: AccountsPerMarket::ACCOUNTS);
        $moves = $market !== [] && $market[AccountsPerMarket::COLUMN] !== $account->country;

        $this->change(sellerId: $sellerId, request: $request, change: function () use ($account, $data, $market, $moves, $sellerId): void {
            $this->vendorWithdrawMethodInfoRepo->updateOrInsert(
                params: ['id' => $account->id, 'user_id' => $sellerId],
                data: $data + $market + ($moves ? ['is_default' => 0] : []),
            );

            if ($moves) {
                $this->markTheOnlyMethodAsTheDefault(sellerId: $sellerId, country: $market[AccountsPerMarket::COLUMN]);
            }
        });
    }

    /** Make an account the one in use: of its market, where accounts name one, and of the shop, where they do not. */
    public function makeTheDefault(VendorWithdrawMethodInfo $account, Request $request): void
    {
        $sellerId = (int) $account->user_id;

        $this->change(sellerId: $sellerId, request: $request, change: function () use ($account, $sellerId): void {
            $this->vendorWithdrawMethodInfoRepo->updateWhere(params: $this->accountsOfOneMarket(sellerId: $sellerId, country: $account->country), data: ['is_default' => 0]);
            $this->vendorWithdrawMethodInfoRepo->updateWhere(params: ['id' => $account->id, 'user_id' => $sellerId], data: ['is_default' => 1, 'is_active' => 1]);
        });
    }

    public function setStatus(int $sellerId, mixed $accountId, mixed $status, Request $request): void
    {
        $this->change(sellerId: $sellerId, request: $request, change: fn (): bool => $this->vendorWithdrawMethodInfoRepo->updateWhere(
            params: ['id' => $accountId, 'user_id' => $sellerId],
            data: ['is_active' => $status ?? 0],
        ));
    }

    public function delete(int $sellerId, mixed $accountId, Request $request): void
    {
        $this->change(sellerId: $sellerId, request: $request, change: fn (): bool => $this->vendorWithdrawMethodInfoRepo->delete(params: ['id' => $accountId, 'user_id' => $sellerId]));
    }

    /** @param Closure(): mixed $change */
    private function change(int $sellerId, Request $request, Closure $change): void
    {
        $this->destinations->change(sellerId: $sellerId, change: $change, changedBy: $sellerId, ip: $request->ip());
    }

    /** @return array<string, int|string|null> the accounts among which one is the default */
    private function accountsOfOneMarket(int $sellerId, ?string $country): array
    {
        return ['user_id' => $sellerId] + ($this->tellsMarketsApart() ? [AccountsPerMarket::COLUMN => $country] : []);
    }

    private function tellsMarketsApart(): bool
    {
        return AccountsPerMarket::areToldApartIn(AccountsPerMarket::ACCOUNTS);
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
