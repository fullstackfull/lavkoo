<?php

namespace Tests\Support\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelStep;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Contracts\ReconcilesSubmissions;
use App\Services\Fulfillment\Contracts\ServesOneAccount;
use App\Services\Fulfillment\Contracts\TakesStepsOfAParcel;
use App\Services\Fulfillment\Data\CancellationResult;
use App\Services\Fulfillment\Data\CapabilityState;
use App\Services\Fulfillment\Data\ConnectionTestResult;
use App\Services\Fulfillment\Data\PreflightResult;
use App\Services\Fulfillment\Data\ReadinessReport;
use App\Services\Fulfillment\Data\StatusSnapshot;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Support\ProviderAccount;
use Closure;
use RuntimeException;

/** A shipping company nobody knows, for the shop's own goods. It reaches no network; what it was asked is written here. */
final class SimulatedCarrier implements ProviderAdapter, ReconcilesSubmissions, ServesOneAccount, TakesStepsOfAParcel
{
    /** @var array<string, string> the company's own orders: its number by the booking reference it was asked under */
    public array $booked = [];

    /** @var list<array{reference: string, cash: float, currency: string, account: int|null}> */
    public array $asked = [];

    public bool $losesItsAnswer = false;

    /** @var (Closure(ProviderFulfillment): ?StatusSnapshot)|null */
    public ?Closure $tells = null;

    /** @var list<string> */
    public array $stepsAsked = [];

    /** @var list<StepOfAParcel> */
    public array $steps = [StepOfAParcel::Pickup, StepOfAParcel::PickupChange, StepOfAParcel::BringBack];

    private ?int $account = null;

    public function __construct(private readonly string $code)
    {
    }

    public static function declared(string $code, array $with = []): self
    {
        $carrier = new self($code);
        app()->instance('simulated-carrier.' . $code, $carrier);
        config(['fulfillment.providers.' . $code => $with + [
            'label' => ucfirst($code), 'reference_code' => strtoupper(substr($code, 0, 2)), 'role' => 'shipping_only', 'supplies_goods' => false, 'adapter' => 'simulated-carrier.' . $code,
            'money_of_own_goods' => MoneyOfOwnGoods::class, 'units_of_own_goods' => UnitsOfAnOrder::class, 'routes' => ['*:*'], 'cash_on_delivery_routes' => ['*:*'], 'secret_keys' => ['api_key'],
        ]]);

        return $carrier;
    }

    public function forAccount(ProviderAccount $account): ProviderAdapter
    {
        $this->account = $account->id;

        return $this;
    }

    public function code(): ProviderIdentity
    {
        return ConfiguredProvider::fromConfig($this->code) ?? throw new RuntimeException('not declared');
    }

    public function readiness(): ReadinessReport
    {
        return new ReadinessReport(configured: true, missing: [], capabilities: ['dispatch' => new CapabilityState('dispatch', CapabilityState::ENABLED)]);
    }

    public function testConnection(): ConnectionTestResult
    {
        return new ConnectionTestResult(ok: true, message: 'ok');
    }

    public function preflight(ProviderFulfillment $fulfillment): PreflightResult
    {
        return PreflightResult::passed();
    }

    public function submit(ProviderFulfillment $fulfillment, bool $dryRun): SubmissionResult
    {
        $reference = self::bookingReferenceOf($fulfillment);
        $this->asked[] = ['reference' => $reference, 'cash' => (float) $fulfillment->cod_amount, 'currency' => (string) $fulfillment->currency, 'account' => $this->account];
        $this->booked[$reference] = strtoupper($this->code) . '-' . (count($this->booked) + 1);

        return $this->losesItsAnswer
            ? SubmissionResult::ambiguous('timeout', 'no answer')
            : SubmissionResult::accepted($this->booked[$reference], trackingNumber: 'T' . $this->booked[$reference]);
    }

    public function reconcileSubmission(ProviderFulfillment $fulfillment): SubmissionResult
    {
        $number = $this->booked[self::bookingReferenceOf($fulfillment)] ?? null;

        return $number === null || $this->losesItsAnswer ? SubmissionResult::ambiguous('not_found', 'not found') : SubmissionResult::accepted($number, trackingNumber: 'T' . $number);
    }

    public function cancel(ProviderFulfillment $fulfillment): CancellationResult
    {
        return CancellationResult::requested();
    }

    public function fetchStatus(ProviderFulfillment $fulfillment): ?StatusSnapshot
    {
        return $this->tells === null ? null : ($this->tells)($fulfillment);
    }

    public function mapStatus(string $providerStatus): ?FulfillmentStatus
    {
        return FulfillmentStatus::tryFrom($providerStatus);
    }

    public function stepsItTakes(): array
    {
        return $this->steps;
    }

    public function take(ProviderFulfillment $parcel, CarrierParcelStep $step): DeskAnswer
    {
        $this->stepsAsked[] = $step->kind->value;

        return $this->losesItsAnswer ? DeskAnswer::unknown('no answer') : DeskAnswer::done('STEP-' . $step->id);
    }

    private static function bookingReferenceOf(ProviderFulfillment $fulfillment): string
    {
        return (string) CarrierParcel::where('provider_fulfillment_id', $fulfillment->id)->value('booking_reference');
    }
}
