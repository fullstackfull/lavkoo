<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\CarrierOperation;
use App\Models\CarrierAccount;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Decision\Accounts\OperationGate;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderConfig;
use LogicException;

/**
 * The companies the shop speaks to directly, and their accounts as the book of accounts keeps them.
 *
 * An account may hold the keys of several services, and each of them has an address and numbers of its own: whoever asks names the service, and gets the
 * account as that service sees it.
 */
class DirectCompanies
{
    public const WEBHOOK_KEY = 'webhook_key';

    /** A file typed by a person is read where the owner opened that for the account: it asks the company nothing, so no operation of its stands for it. */
    public const READS_FILES = 'reads_files';

    private const PUBLIC_KEY = 'public_key';

    public function __construct(
        private readonly OperationGate $gate,
        private readonly StandingOfAccounts $standing,
    ) {
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(array_filter((array) config('fulfillment.providers'), static fn (array $entry): bool => isset($entry['desks'])));
    }

    /** A shop that never wrote an account down is known by its settings, and its database is asked nothing. */
    public static function wereEverOpened(): bool
    {
        return DecisionRecords::began();
    }

    public static function identity(string $code): ConfiguredProvider
    {
        return ConfiguredProvider::fromConfig($code) ?? throw new LogicException($code . ' is not declared in config/fulfillment.php.');
    }

    /** @return list<DirectService> */
    public static function servicesOf(string $code): array
    {
        return array_map(DirectService::from(...), array_keys((array) config('fulfillment.providers.' . $code . '.desks')));
    }

    public static function serviceOf(ProviderConfig $account): DirectService
    {
        return DirectService::from($account->string('service'));
    }

    /** The account as a whole, for what is not of one service. */
    public function whole(int $id): ?ProviderConfig
    {
        foreach (DirectSchema::ready() ? self::codes() : [] as $code) {
            $row = CarrierAccountBook::of($code)->find($id);
            if ($row !== null) {
                return CarrierAccountBook::of($code)->account($id)?->seenWith([self::PUBLIC_KEY => $row->public_key, 'currency' => $row->parcel_currency]);
            }
        }

        return null;
    }

    public function account(int $id, DirectService $service): ?ProviderConfig
    {
        $whole = $this->whole($id);

        return $whole === null || !in_array($service, self::servicesOf($whole->provider->code()), true) ? null : $whole->seenWith(
            ['service' => $service->value],
            (string) config('fulfillment.providers.' . $whole->provider->code() . ".environments.{$service->value}." . $whole->string('environment')),
        );
    }

    /** @throws DirectRefusal */
    public function accountOrRefuse(int $id, DirectService $service): ProviderConfig
    {
        return $this->account($id, $service) ?? throw DirectRefusal::because('provider_account_missing');
    }

    /** @throws DirectRefusal where the operation is not open for this service */
    public function opened(int $id, DirectService $service, CarrierOperation $operation): ProviderConfig
    {
        $account = $this->accountOrRefuse($id, $service);
        $this->mustBeOpen($account, $operation);

        return $account;
    }

    /** What is asked here was asked by a person, or by the dispatcher that waits for one where the operation does. @throws DirectRefusal */
    public function mustBeOpen(ProviderConfig $account, CarrierOperation $operation): void
    {
        try {
            $this->gate->mustBeOpen(account: StandingOfAccounts::named($account), operation: $operation, service: $account->string('service') ?: null, isApproved: true);
        } catch (NotAllowed $shut) {
            throw DirectRefusal::saying(...$shut->reasons);
        }
    }

    public function isOpen(ProviderConfig $account, CarrierOperation $operation): bool
    {
        try {
            $this->mustBeOpen($account, $operation);
        } catch (DirectRefusal) {
            return false;
        }

        return true;
    }

    /** What the door of every request asks, by the name of the request. @throws ProviderUnavailableException */
    public function mustLetPass(ProviderConfig $account, CompanyOperation $operation): void
    {
        $this->gate->mustBeOpenFor(account: StandingOfAccounts::named($account), call: $operation->value, method: $operation->method());
    }

    /** @throws DirectRefusal where nobody opened files for this account */
    public static function mustReadFiles(ProviderConfig $account): void
    {
        if (!$account->enabled || !$account->bool(self::READS_FILES)) {
            throw DirectRefusal::because('direct_files_are_not_read');
        }
    }

    /**
     * Whether something new may be booked, and brought to this country where one is named: the account goes on, its contract covers today, the road is open
     * with all its facts, and so is its cash where there is some.
     *
     * @throws DirectRefusal
     */
    public function mustBook(ProviderConfig $account, ?string $to = null, float $cash = 0.0): void
    {
        $standing = $this->standing->ofConfig($account);
        $reasons = $standing->whyItCannotBook();
        $road = $to === null ? null : $standing->road(from: $account->country, to: $to, service: $account->string('service'));
        $reasons = [...$reasons, ...($cash > 0 ? $road?->cashReasons : $road?->reasons) ?? []];
        if ($reasons !== []) {
            throw DirectRefusal::saying(...$reasons);
        }
        $limits = array_filter([$road?->mostCash, config('fulfillment.providers.' . $account->provider->code() . '.most_cash')], is_numeric(...));
        if ($limits !== [] && $cash > (float) min($limits)) {
            throw DirectRefusal::because('direct_cash_is_over_the_limit');
        }
    }

    public function desk(ProviderConfig $account): CompanyDesk
    {
        return app(config('fulfillment.providers.' . $account->provider->code() . '.desks.' . $account->string('service')));
    }

    /** @throws DirectRefusal where no goods of the shop stand with this service */
    public function warehouse(ProviderConfig $account): KeepsGoods
    {
        $desk = $this->desk($account);

        return $desk instanceof KeepsGoods ? $desk : throw DirectRefusal::because('direct_no_goods_stand_there');
    }

    public function places(ProviderConfig $account): DirectPlaces
    {
        return app(config('fulfillment.providers.' . $account->provider->code() . '.places'));
    }

    /** @return list<string> the keys this service cannot work without and the account does not have */
    public static function keysMissing(ProviderConfig $account): array
    {
        $client = config('fulfillment.providers.' . $account->provider->code() . '.client');

        return array_values(array_filter($client::keysOf(self::serviceOf($account)), static fn (string $key): bool => !$account->hasSecret($key)));
    }

    /** @return list<ProviderConfig> the account as each service it has the keys of sees it */
    public function servicesIn(ProviderConfig $account): array
    {
        $each = array_map(fn (DirectService $service): ?ProviderConfig => $this->account((int) $account->accountId, $service), self::servicesOf($account->provider->code()));

        return array_values(array_filter($each, static fn (?ProviderConfig $one): bool => $one !== null && self::keysMissing($one) === []));
    }

    /** The account a public address belongs to, whatever its company. */
    public function withPublicKey(string $key): ?ProviderConfig
    {
        foreach (self::wereEverOpened() && DirectSchema::ready() ? self::codes() : [] as $code) {
            $row = CarrierAccountBook::of($code)->withPublicKey($key);
            if ($row instanceof CarrierAccount) {
                return $this->whole($row->id);
            }
        }

        return null;
    }
}
