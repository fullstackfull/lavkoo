<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierAccount;
use App\Models\CarrierParcelStep;
use App\Models\EntrustedParcel;
use App\Models\EntrustedPickup;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use App\Services\Fulfillment\Providers\Entrusted\CompanyAnswer;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedAddress;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asks Bosta's courier to come to a place of the shop, once for a place and a day (docs.bosta.co/api, Pickups, version 2.0.0, read 2027-01-01). The
 * specification lets only a signed-in person's token do it, and its guide to API keys says a key may: which is true shows at the first real answer.
 */
class BostaPickups
{
    private const PLACES_ON_A_PAGE = 50;
    private const MOST_PAGES = 20;

    public function __construct(
        private readonly EntrustedCompanies $companies,
        private readonly BostaClient $client,
        private readonly StepsOfAParcel $steps,
    ) {
    }

    /** @return list<array{id: string, name: string, is_default: bool}> the places Bosta keeps for this account @throws EntrustedRefusal */
    public function locations(int $accountId): array
    {
        $account = $this->opened($accountId, CarrierOperation::ReadPlaces);
        $places = [];
        for ($page = 1; $page <= self::MOST_PAGES; $page++) {
            $answer = $this->client->ask($account, BostaOperation::Locations, ['page' => $page, 'limit' => self::PLACES_ON_A_PAGE]);
            if (!$answer->ok()) {
                throw EntrustedRefusal::because('entrusted_company_does_not_answer', (string) $answer->message);
            }
            $rows = $answer->rows('data.list');
            foreach ($rows as $row) {
                $id = CompanyAnswer::word($row['_id'] ?? null);
                if ($id !== null) {
                    $places[$id] = ['id' => $id, 'name' => (string) CompanyAnswer::word($row['locationName'] ?? null), 'is_default' => ($row['isDefault'] ?? false) === true];
                }
            }
            if ($rows === [] || $page >= (int) $answer->get('data.pages', 1)) {
                break;
            }
        }

        return array_values($places);
    }

    /**
     * Keeps the places Bosta listed with the account, where a person says which warehouse of the shop each of them is. A place somebody does not use stays unused,
     * and one Bosta lists no more is used no more.
     *
     * @return list<array<string, mixed>>
     * @throws EntrustedRefusal
     */
    public function keepLocations(int $accountId): array
    {
        $listed = array_column($this->locations($accountId), null, 'id');
        $known = array_column($this->companies->whole($accountId)->list('pickup_places'), null, 'code');
        $gone = array_map(static fn (array $place): array => ['is_used' => false] + $place, array_diff_key($known, $listed));
        $places = array_values(array_map(static fn (array $place): array => ['code' => $place['id'], 'name' => $place['name']] + ($known[$place['id']] ?? ['is_used' => true]), $listed) + $gone);
        CarrierAccountBook::of(BostaConnector::CODE)->save($accountId, settings: ['pickup_places' => $places]);

        return $places;
    }

    /** @param array{name: string, phone: string} $contact who hands the parcels over @throws EntrustedRefusal where nothing was asked */
    public function ask(int $accountId, string $leavesFrom, string $day, array $contact, ?int $madeBy = null): EntrustedPickup
    {
        $account = $this->opened($accountId, CarrierOperation::AskPickup);
        $this->companies->mustBook($account);
        if (!Carbon::hasFormat($day, 'Y-m-d') || Carbon::parse($day)->lt(today())) {
            throw EntrustedRefusal::because('entrusted_day_is_not_right');
        }

        $pickup = DB::transaction(function () use ($accountId, $leavesFrom, $day, $madeBy): EntrustedPickup {
            CarrierAccount::whereKey($accountId)->lockForUpdate()->first();
            if (EntrustedPickup::where('carrier_account_id', $accountId)->where('leaves_from', $leavesFrom)->whereDate('wanted_on', $day)->whereIn('state', [EntrustedPickup::ASKED, EntrustedPickup::MADE])->exists()) {
                throw EntrustedRefusal::because('entrusted_courier_was_asked_for_that_day');
            }
            $waiting = self::waitingAt($accountId, $leavesFrom);
            if ($waiting->isEmpty()) {
                throw EntrustedRefusal::because('entrusted_nothing_waits_there');
            }
            $pickup = EntrustedPickup::create(['carrier_account_id' => $accountId, 'leaves_from' => $leavesFrom, 'wanted_on' => $day, 'parcels' => $waiting->count(), 'state' => EntrustedPickup::ASKED, 'made_by' => $madeBy]);
            foreach ($waiting as $parcel) {
                $before = $parcel->pickup_id === null ? null : StepsOfAParcel::pickupOf($parcel->provider_fulfillment_id);
                $before === null || $this->steps->calledOff($before, translate('the_day_of_this_visit_passed_and_the_parcel_is_still_here'));
                $this->steps->open($parcel->fulfillment, StepOfAParcel::Pickup, 'visit:' . $pickup->id, $pickup->wanted_on, $madeBy);
                $parcel->update(['pickup_id' => $pickup->id]);
            }

            return $pickup;
        });
        $numbers = $pickup->waybills()->orderBy('id')->pluck('remote_id')->all();
        try {
            $answer = $this->client->ask($account, BostaOperation::AskPickup, EntrustedAddress::filled([
                'businessLocationId' => $leavesFrom, 'scheduledDate' => $day, 'contactPerson' => $contact, 'numberOfParcels' => count($numbers), 'trackingNumbers' => $numbers,
            ]));
        } catch (ProviderUnavailableException $shut) {
            $this->wasRefused($pickup, $shut->getMessage());
            throw EntrustedRefusal::because('entrusted_errand_was_not_sent', $shut->getMessage());
        }
        match (true) {
            $answer->ok() && $answer->text('data._id') !== null => $this->stands($pickup, $answer->text('data._id'), $answer->text('data.state')),
            $answer->ok(), $answer->isUnknown() => $pickup->update(['last_error' => mb_substr((string) $answer->message, 0, 255)]),
            default => $this->wasRefused($pickup, $answer->message),
        };

        return $pickup->refresh();
    }

    /** Looks for a visit whose answer was lost, or for how one stands. It asks for no courier. */
    public function refresh(EntrustedPickup $pickup): void
    {
        $account = $this->companies->accountOrRefuse($pickup->carrier_account_id, EntrustedService::Shipping);
        $answer = $this->client->ask($account, BostaOperation::FindPickups, ['page' => 1, 'limit' => self::PLACES_ON_A_PAGE, 'businessLocationId' => $pickup->leaves_from]);
        $day = $pickup->wanted_on->format('Y-m-d');
        foreach ($answer->ok() ? $answer->rows('data.list') : [] as $row) {
            $isIt = $pickup->remote_id === null ? str_starts_with((string) CompanyAnswer::word($row['scheduledDate'] ?? null), $day) : ($row['_id'] ?? null) === $pickup->remote_id;
            if ($isIt && CompanyAnswer::word($row['_id'] ?? null) !== null) {
                $pickup->state === EntrustedPickup::ASKED
                    ? $this->stands($pickup, $row['_id'], CompanyAnswer::word($row['state'] ?? null))
                    : $pickup->update(['remote_id' => $row['_id'], 'status_word' => CompanyAnswer::word($row['state'] ?? null), 'last_error' => null]);

                return;
            }
        }
    }

    /** @throws EntrustedRefusal where it still stands */
    public function cancel(EntrustedPickup $pickup): void
    {
        $account = $this->opened($pickup->carrier_account_id, CarrierOperation::CancelPickup);
        if ($pickup->state !== EntrustedPickup::MADE) {
            throw EntrustedRefusal::because('entrusted_waits_for_the_company');
        }
        $answer = $this->client->ask($account, BostaOperation::DeletePickup, about: ['number' => (string) $pickup->remote_id]);
        if (!$answer->ok()) {
            throw EntrustedRefusal::because('entrusted_company_refused', (string) $answer->message);
        }
        DB::transaction(function () use ($pickup): void {
            $this->stepsOf($pickup)->each(fn (CarrierParcelStep $step) => $this->steps->calledOff($step, translate('this_visit_was_called_off')));
            $pickup->update(['state' => EntrustedPickup::CANCELLED]);
            $pickup->waybills()->update(['pickup_id' => null]);
        });
    }

    /** @return Collection<int, EntrustedParcel> booked, not handed over, and in no visit that is still to come */
    private static function waitingAt(int $accountId, string $leavesFrom): Collection
    {
        return EntrustedParcel::with('fulfillment')->where('carrier_account_id', $accountId)->where('leaves_from', $leavesFrom)->where('state', EntrustedParcel::MADE)->whereNotNull('remote_id')
            ->where(static fn ($free) => $free->whereNull('pickup_id')->orWhereIn('pickup_id', EntrustedPickup::whereDate('wanted_on', '<', today())->select('id')))
            ->whereHas('fulfillment', static fn ($shipment) => $shipment->where('status', 'submitted'))->orderBy('id')->get();
    }

    private function stands(EntrustedPickup $pickup, string $remoteId, ?string $word): void
    {
        DB::transaction(function () use ($pickup, $remoteId, $word): void {
            $pickup->update(['state' => EntrustedPickup::MADE, 'remote_id' => $remoteId, 'status_word' => $word, 'last_error' => null]);
            $this->stepsOf($pickup)->each(fn (CarrierParcelStep $step) => $this->steps->learned($step, DeskAnswer::done($remoteId)));
        });
    }

    private function wasRefused(EntrustedPickup $pickup, ?string $why): void
    {
        DB::transaction(function () use ($pickup, $why): void {
            $this->stepsOf($pickup)->each(fn (CarrierParcelStep $step) => $this->steps->learned($step, DeskAnswer::refused($why)));
            $pickup->update(['state' => EntrustedPickup::REFUSED, 'last_error' => mb_substr((string) $why, 0, 255)]);
            $pickup->waybills()->update(['pickup_id' => null]);
        });
    }

    /** Every parcel of a visit has its own step in the shared book, and they are answered together. @return Collection<int, CarrierParcelStep> */
    private function stepsOf(EntrustedPickup $pickup): Collection
    {
        return $pickup->waybills()->pluck('provider_fulfillment_id')->map(static fn (int $id): ?CarrierParcelStep => StepsOfAParcel::pickupOf($id))->filter()->values();
    }

    /** @throws EntrustedRefusal */
    private function opened(int $accountId, CarrierOperation $operation): ProviderConfig
    {
        $account = $this->companies->opened($accountId, EntrustedService::Shipping, $operation);

        return $account->provider->code() === BostaConnector::CODE ? $account : throw EntrustedRefusal::because('entrusted_company_has_no_such_errand');
    }
}
