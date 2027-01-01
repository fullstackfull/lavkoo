<?php

namespace App\Services\Payments\Panel\Contracts;

use App\Exceptions\GatewayAccountRefusedException;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\NewMerchantAccount;
use SensitiveParameter;

/** The merchant accounts of this shop, without a single secret in an answer. An account is switched on and off, and given markets, through PaymentSettings. */
interface MerchantAccounts
{
    /** @return list<AccountCard> those governed by assignments and those of the old way */
    public function all(): array;

    public function find(int $id): ?AccountCard;

    /** Stored switched off and with no market. @throws GatewayAccountRefusedException */
    public function open(NewMerchantAccount $account): AccountCard;

    /**
     * A blank field keeps the stored key. New keys have to be checked or confirmed again before the account takes another payment.
     *
     * @param array<string, string|null> $secrets
     * @throws GatewayAccountRefusedException
     */
    public function write(int $id, string $label, bool $isSharedOutside, #[SensitiveParameter] array $secrets, int $adminId): AccountCard;

    /** Takes no money, registers no address and changes nothing at the provider. Where the provider knew the account, it may be used from then on. */
    public function check(int $id, int $adminId): ConnectionCheck;

    /** A person says that the keys are of this merchant, for a provider that cannot be asked. @throws GatewayAccountRefusedException */
    public function confirm(int $id, int $adminId): AccountCard;
}
