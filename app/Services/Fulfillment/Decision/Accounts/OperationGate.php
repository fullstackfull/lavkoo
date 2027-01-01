<?php

namespace App\Services\Fulfillment\Decision\Accounts;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\OperationMode;
use App\Models\CarrierAccount;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\DocumentedOperation;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ExternalOperations;

/**
 * Whether an operation may leave for an account now. A connector asks it before it makes a request, and `ProviderHttp` asks once more at the door for every
 * new account, so a connector that forgot sends nothing that is closed.
 *
 * The switches of the environment stand above it: what it lets through they may still hold.
 */
final readonly class OperationGate
{
    public function __construct(private StandingOfAccounts $standing)
    {
    }

    /**
     * @param bool $isApproved a person said yes to this very one
     * @throws NotAllowed
     */
    public function mustBeOpen(AccountOfACompany $account, CarrierOperation $operation, ?string $service = null, bool $isApproved = false): void
    {
        $standing = $this->standing->of($account);
        $why = match ($standing->modeOf($operation, $service)) {
            OperationMode::Closed => ['this_operation_is_closed_on_this_account', 'open_the_operation_for_the_account'],
            OperationMode::Simulated => ['this_operation_is_only_rehearsed_on_this_account', 'open_the_operation_for_the_account'],
            OperationMode::AfterApproval => $isApproved ? null : ['this_operation_waits_for_an_approval', 'approve_it'],
            OperationMode::ReadOnly, OperationMode::ByItself => null,
        };
        if ($why !== null) {
            throw new NotAllowed([new Reason(key: $why[0], with: ['account' => $standing->name(), 'operation' => translate($operation->labelKey())], repairKey: $why[1])]);
        }
    }

    /**
     * At the door, by the name of the request. Whether a person approved it is not known here, and neither is the service: it passes where the operation is
     * open for the account or for any service the connector names for it.
     *
     * @throws ProviderUnavailableException nothing was sent
     */
    public function mustBeOpenFor(AccountOfACompany $account, string $call, string $method): void
    {
        $kind = ExternalOperations::kindOf($call, $method);
        if ($kind === ExternalOperations::AUTH) {
            return;
        }
        $standing = $this->standing->of($account);
        $services = [null, ...array_column($standing->describes?->services ?? [], 'code')];
        $carriesIt = static fn (DocumentedOperation $documented): bool => in_array($call, $documented->calls, true);

        foreach (array_filter($standing->describes?->operations ?? [], $carriesIt) as $documented) {
            foreach ($documented->services === [] ? $services : $documented->services as $service) {
                $mode = $standing->modeOf($documented->operation, $service);
                if ($mode !== OperationMode::Closed && !($kind === ExternalOperations::WRITE && in_array($mode, [OperationMode::Simulated, OperationMode::ReadOnly], true))) {
                    return;
                }
            }
        }

        throw new ProviderUnavailableException("'{$call}' is not open on account {$account->key()}; nothing was sent.");
    }

    public static function isAskedAbout(?int $accountId): bool
    {
        return $accountId !== null && $accountId >= CarrierAccount::FIRST_NUMBER;
    }
}
