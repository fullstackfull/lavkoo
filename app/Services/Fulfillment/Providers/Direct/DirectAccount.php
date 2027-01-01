<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\OperationMode;
use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\RoadAnswer;
use App\Services\Fulfillment\Support\ProviderConfig;
use RuntimeException;

/**
 * One account of a carrier without a platform between. What it may do, in which role and on which road is written in the book of the accounts and read from
 * there alone ({@see StandingOfAnAccount}); what is here beside it is only how this kind of carrier asks.
 */
abstract readonly class DirectAccount
{
    public const CODE = '';

    private StandingOfAnAccount $standing;

    final public function __construct(public ProviderConfig $config)
    {
        $this->standing = app(StandingOfAccounts::class)->ofConfig($config);
    }

    public static function identity(): ProviderIdentity
    {
        return ConfiguredProvider::fromConfig(static::CODE) ?? throw new RuntimeException("'" . static::CODE . "' is not declared in config/fulfillment.php.");
    }

    /** The account of this number and never another one in its place. */
    public static function numbered(int $id): static
    {
        return new static(CarrierAccountBook::of(static::CODE)->account($id) ?? throw DirectRefusal::because('provider_account_missing'));
    }

    /** Is this operation open, whether by itself or once a person approved it? */
    public function lets(CarrierOperation $operation): bool
    {
        return in_array($this->modeOf($operation), $operation->isWrite() ? [OperationMode::AfterApproval, OperationMode::ByItself] : [OperationMode::ReadOnly], true);
    }

    public function modeOf(CarrierOperation $operation): OperationMode
    {
        return $this->config->accountId === null ? OperationMode::Closed : $this->standing->modeOf($operation);
    }

    /** @param bool $isApproved a person said yes to this very one @throws DirectRefusal */
    public function mustLet(CarrierOperation $operation, bool $isApproved = false): void
    {
        if (!$this->lets($operation)) {
            throw DirectRefusal::because('direct_this_ability_is_closed');
        }
        if ($this->modeOf($operation) === OperationMode::AfterApproval && !$isApproved) {
            $this->refuseFor([new Reason(key: 'this_operation_waits_for_an_approval', with: ['account' => $this->standing->name(), 'operation' => translate($operation->labelKey())])]);
        }
    }

    public function isInRole(CarrierRole $role): bool
    {
        return $this->config->accountId !== null && $this->standing->whyNotInRole($role, null) === [];
    }

    /** @throws DirectRefusal */
    public function mustBeInRole(CarrierRole $role): void
    {
        $this->refuseFor($this->standing->whyNotInRole($role, null));
    }

    /** @throws DirectRefusal where nothing new may be booked on the account as a whole: switched off, stopped, or its contract does not cover today */
    public function mustTakeBookings(): void
    {
        $this->refuseFor($this->standing->whyItCannotBook());
    }

    public function road(string $from, string $to): RoadAnswer
    {
        return $this->standing->road($from, $to);
    }

    /**
     * Where parcels of this account are collected. A place where somebody else packs (`packed_by_another`) says whether a waybill of this account is
     * accepted there (`accepts_our_waybill`); until it does, none is made for it, because the one who packs makes their own.
     *
     * @return array<string, mixed>|null
     */
    public function place(string $code): ?array
    {
        $place = collect((array) $this->config->get('pickup_places'))->first(static fn (mixed $place): bool => is_array($place) && ($place['code'] ?? null) === $code);

        return $place !== null && filter_var($place['is_used'] ?? false, FILTER_VALIDATE_BOOLEAN) ? $place : null;
    }

    /** @param list<Reason> $reasons */
    private function refuseFor(array $reasons): void
    {
        if ($reasons !== []) {
            throw new DirectRefusal((new NotAllowed($reasons))->getMessage());
        }
    }
}
