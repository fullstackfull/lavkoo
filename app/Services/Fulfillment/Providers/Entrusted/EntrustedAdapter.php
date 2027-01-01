<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcelStep;
use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Contracts\ReconcilesSubmissions;
use App\Services\Fulfillment\Contracts\SaysWhatAStepNeeds;
use App\Services\Fulfillment\Contracts\ServesOneAccount;
use App\Services\Fulfillment\Contracts\TakesStepsOfAParcel;
use App\Services\Fulfillment\Data\CancellationResult;
use App\Services\Fulfillment\Data\CapabilityState;
use App\Services\Fulfillment\Data\ConnectionTestResult;
use App\Services\Fulfillment\Data\PreflightResult;
use App\Services\Fulfillment\Data\ReadinessReport;
use App\Services\Fulfillment\Data\StatusSnapshot;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Oto\OtoOrderGuard;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\PiiRedactor;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RequestFingerprint;
use App\Services\Fulfillment\Support\SecretRedactor;

/** How the shipping engine speaks to a company directly. What differs between services is the desk; what is the same for every one of them is here. */
abstract class EntrustedAdapter implements ProviderAdapter, ReconcilesSubmissions, SaysWhatAStepNeeds, ServesOneAccount, TakesStepsOfAParcel
{
    private ?ProviderAccount $account = null;

    public function __construct(
        protected readonly EntrustedCompanies $companies,
        private readonly EntrustedBooking $booking,
        private readonly OtoOrderGuard $guard,
        private readonly EntrustedStockBook $stock,
        private readonly EntrustedErrands $errands,
    ) {
    }

    /** One question that changes nothing and is answered only to somebody who signed in. */
    abstract protected function ask(ProviderConfig $account): CompanyAnswer;

    /** Its key in `config/fulfillment.php`. */
    abstract protected static function company(): string;

    public function forAccount(ProviderAccount $account): ProviderAdapter
    {
        $bound = clone $this;
        $bound->account = $account;

        return $bound;
    }

    public function code(): ProviderIdentity
    {
        return EntrustedCompanies::identity(static::company());
    }

    /** What an account says of itself until somebody sets it. @return array<string, mixed> */
    public static function defaultSettings(): array
    {
        return ['cod_verified' => false, 'stock_minutes' => 30, EntrustedCompanies::READS_FILES => false];
    }

    public function readiness(): ReadinessReport
    {
        $whole = $this->account?->id === null ? null : $this->companies->whole($this->account->id);
        $services = $whole === null ? [] : $this->companies->servicesIn($whole);
        $missing = match (true) {
            $whole === null => ['account'],
            $services === [] => EntrustedCompanies::keysMissing($this->companies->account($this->account->id, EntrustedCompanies::servicesOf(static::company())[0])),
            default => [],
        };
        $capabilities = [];
        foreach (CarrierOperation::cases() as $operation) {
            $capabilities[$operation->value] = new CapabilityState(key: $operation->value, state: $this->stateOf($services, [$operation]));
        }
        $capabilities['dispatch'] = new CapabilityState(key: 'dispatch', state: $this->stateOf($services, [CarrierOperation::BookParcel, CarrierOperation::OrderPreparing]));

        return new ReadinessReport(configured: $missing === [], missing: $missing, capabilities: $capabilities);
    }

    /** Every service the account has the keys of is asked, and one that does not answer fails the check. */
    public function testConnection(): ConnectionTestResult
    {
        $whole = $this->companies->whole((int) $this->account?->id) ?? throw new ProviderUnavailableException(translate('provider_account_missing'));
        $result = new ConnectionTestResult(ok: false, message: translate('entrusted_key_is_missing'));
        foreach ($this->companies->servicesIn($whole) as $account) {
            $result = $this->check($account);
            if (!$result->ok) {
                break;
            }
        }
        CarrierAccountBook::of(static::company())->noteCheck(id: (int) $whole->accountId, passed: $result->ok, said: $result->message);

        return $result;
    }

    /** Judged from what is kept here, since it is asked under a lock: nothing is sent by it. */
    public function preflight(ProviderFulfillment $fulfillment): PreflightResult
    {
        $parcel = EntrustedParcel::ofShipment($fulfillment->id);
        $order = Order::find($fulfillment->order_id);
        if ($parcel === null || $order === null || $parcel->carrier_account_id !== $this->account?->id) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, translate('entrusted_parcel_was_not_planned'));
        }
        $account = $this->config($parcel);
        try {
            $this->companies->mustBeOpen($account, $parcel->service->books());
            $this->companies->mustBook($account, to: DestinationCountry::deliveryOf($order->id) ?? $account->country, cash: (float) $fulfillment->cod_amount);
        } catch (EntrustedRefusal $shut) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, $shut->getMessage());
        }
        $refusal = $this->guard->refusal($order);
        if ($refusal !== null) {
            return PreflightResult::hold(HoldReason::MANUAL, translate($refusal));
        }
        if ($fulfillment->currency !== $account->string('currency')) {
            return PreflightResult::hold(HoldReason::CURRENCY_UNCONVERTIBLE, translate('entrusted_currency_is_another'));
        }
        $door = EntrustedAddress::of($order, $account->country);
        if ($door->missing() !== null) {
            return $door->mobile === null ? PreflightResult::hold(HoldReason::PHONE_INVALID) : PreflightResult::hold(HoldReason::ADDRESS_INCOMPLETE, translate($door->missing()));
        }
        $refusal = $this->companies->desk($account)->refusal($fulfillment, $parcel, $order, $account);
        if ($refusal !== null) {
            return PreflightResult::hold(HoldReason::MANUAL, translate($refusal));
        }

        return EntrustedCompanies::serviceOf($account) === EntrustedService::Fulfilment && !$this->stock->covers($account, $parcel)
            ? PreflightResult::hold(HoldReason::STOCK_UNAVAILABLE, translate('entrusted_stock_is_old_or_short'))
            : PreflightResult::passed();
    }

    public function submit(ProviderFulfillment $fulfillment, bool $dryRun): SubmissionResult
    {
        $parcel = EntrustedParcel::ofShipment($fulfillment->id);
        $account = $parcel === null ? null : $this->config($parcel);
        $order = Order::find($fulfillment->order_id);
        if ($parcel === null || $order === null) {
            return SubmissionResult::rejected('entrusted_parcel_missing', translate('entrusted_parcel_was_not_planned'));
        }
        $desk = $this->companies->desk($account);
        if ($dryRun) {
            $body = $desk->bodyOf($fulfillment, $parcel, $order, $account);

            return SubmissionResult::dryRun([
                'payload_hash' => RequestFingerprint::of($body),
                'payload_preview' => PiiRedactor::maskContactDetails(SecretRedactor::redact($body)),
            ]);
        }

        return $this->booking->send($desk, $fulfillment, $parcel, $account);
    }

    public function reconcileSubmission(ProviderFulfillment $fulfillment): SubmissionResult
    {
        $parcel = EntrustedParcel::ofShipment($fulfillment->id);
        $account = $parcel === null ? null : $this->config($parcel);

        return $parcel === null
            ? SubmissionResult::ambiguous('entrusted_parcel_missing', translate('entrusted_parcel_was_not_planned'))
            : $this->booking->lookForIt($this->companies->desk($account), $parcel, $account);
    }

    public function cancel(ProviderFulfillment $fulfillment): CancellationResult
    {
        $parcel = EntrustedParcel::ofShipment($fulfillment->id);
        $account = $parcel === null ? null : $this->config($parcel);

        return $parcel === null
            ? CancellationResult::unsupported(translate('entrusted_parcel_was_not_planned'))
            : $this->booking->cancel($this->companies->desk($account), $parcel, $account);
    }

    public function fetchStatus(ProviderFulfillment $fulfillment): ?StatusSnapshot
    {
        $parcel = EntrustedParcel::ofShipment($fulfillment->id);
        $account = $parcel === null ? null : $this->config($parcel);

        return $parcel === null || !$this->companies->isOpen($account, CarrierOperation::Track) ? null : $this->booking->status($this->companies->desk($account), $parcel, $account);
    }

    public function mapStatus(string $providerStatus): ?FulfillmentStatus
    {
        foreach (EntrustedCompanies::servicesOf(static::company()) as $service) {
            $status = app(config('fulfillment.providers.' . static::company() . '.desks.' . $service->value))->statusOf($providerStatus);
            if ($status !== null) {
                return $status;
            }
        }

        return null;
    }

    public function stepsItTakes(): array
    {
        $kinds = [];
        foreach (EntrustedCompanies::servicesOf(static::company()) as $service) {
            $desk = app(config('fulfillment.providers.' . static::company() . '.desks.' . $service->value));
            $kinds = [...$kinds, ...($desk instanceof RunsErrands ? $desk->errands() : [])];
        }

        return array_values(array_unique($kinds, SORT_REGULAR));
    }

    public function reasonsFor(ProviderFulfillment $parcel, StepOfAParcel $kind): array
    {
        return $this->errands->reasonsFor($parcel, $kind);
    }

    public function mustBeAbleToTake(ProviderFulfillment $parcel, StepOfAParcel $kind): void
    {
        $this->errands->mustBeAbleToTake($parcel, $kind);
    }

    public function take(ProviderFulfillment $parcel, CarrierParcelStep $step): DeskAnswer
    {
        return $this->errands->take($parcel, $step);
    }

    private function check(ProviderConfig $account): ConnectionTestResult
    {
        try {
            $this->companies->mustBeOpen($account, CarrierOperation::CheckAccount);
            $answer = $this->ask($account);

            return new ConnectionTestResult(ok: $answer->ok(), message: $answer->ok() ? translate('entrusted_account_answers') : (string) $answer->message, httpStatus: $answer->status);
        } catch (ProviderUnavailableException|EntrustedRefusal $refusal) {
            return new ConnectionTestResult(ok: false, message: $refusal->getMessage());
        }
    }

    /** @param list<ProviderConfig> $services @param list<CarrierOperation> $operations */
    private function stateOf(array $services, array $operations): string
    {
        foreach ($services as $account) {
            foreach ($operations as $operation) {
                if ($this->companies->isOpen($account, $operation)) {
                    return CapabilityState::ENABLED;
                }
            }
        }

        return $services === [] ? CapabilityState::NEEDS_CONFIGURATION : CapabilityState::READY_DISABLED;
    }

    private function config(EntrustedParcel $parcel): ProviderConfig
    {
        return $this->companies->account((int) $this->account?->id, $parcel->service) ?? throw new ProviderUnavailableException(translate('provider_account_missing'));
    }
}
