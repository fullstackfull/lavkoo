<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Models\DirectAccount;
use App\Models\DirectParcel;
use App\Models\DirectPickup;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Direct\CompanyAnswer;
use App\Services\Fulfillment\Providers\Direct\DirectAccounts;
use App\Services\Fulfillment\Providers\Direct\DirectAddress;
use App\Services\Fulfillment\Providers\Direct\DirectCompanies;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\DirectService;
use App\Services\Fulfillment\Providers\Direct\DirectSwitch;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Carbon;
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
        private readonly DirectCompanies $companies,
        private readonly BostaClient $client,
    ) {
    }

    /** @return list<array{id: string, name: string, is_default: bool}> the places Bosta keeps for this account @throws DirectRefusal */
    public function locations(int $accountId): array
    {
        $account = $this->couriers($this->companies->opened($accountId, DirectSwitch::Reading));
        $places = [];
        for ($page = 1; $page <= self::MOST_PAGES; $page++) {
            $answer = $this->client->ask($account->account(), BostaOperation::Locations, ['page' => $page, 'limit' => self::PLACES_ON_A_PAGE]);
            if (!$answer->ok()) {
                throw DirectRefusal::because('direct_company_does_not_answer', (string) $answer->message);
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

    /** @param array{name: string, phone: string} $contact who hands the parcels over @throws DirectRefusal where nothing was asked */
    public function ask(int $accountId, string $leavesFrom, string $day, array $contact, ?int $madeBy = null): DirectPickup
    {
        $account = $this->couriers($this->companies->opened($accountId, DirectSwitch::PickingUp));
        if (!Carbon::hasFormat($day, 'Y-m-d') || Carbon::parse($day)->lt(today())) {
            throw DirectRefusal::because('direct_day_is_not_right');
        }
        $numbers = DirectParcel::where('direct_account_id', $accountId)->where('leaves_from', $leavesFrom)->where('state', DirectParcel::MADE)->whereNotNull('remote_id')
            ->whereHas('fulfillment', static fn ($shipment) => $shipment->where('status', 'submitted'))->orderBy('id')->pluck('remote_id')->all();
        if ($numbers === []) {
            throw DirectRefusal::because('direct_nothing_waits_there');
        }

        $pickup = DB::transaction(static function () use ($accountId, $leavesFrom, $day, $numbers, $madeBy): DirectPickup {
            DirectAccount::whereKey($accountId)->lockForUpdate()->first();
            if (DirectPickup::where('direct_account_id', $accountId)->where('leaves_from', $leavesFrom)->whereDate('wanted_on', $day)->whereIn('state', [DirectPickup::ASKED, DirectPickup::MADE])->exists()) {
                throw DirectRefusal::because('direct_courier_was_asked_for_that_day');
            }

            return DirectPickup::create(['direct_account_id' => $accountId, 'leaves_from' => $leavesFrom, 'wanted_on' => $day, 'parcels' => count($numbers), 'state' => DirectPickup::ASKED, 'made_by' => $madeBy]);
        });
        try {
            $answer = $this->client->ask($account->account(), BostaOperation::AskPickup, DirectAddress::filled([
                'businessLocationId' => $leavesFrom, 'scheduledDate' => $day, 'contactPerson' => $contact, 'numberOfParcels' => count($numbers), 'trackingNumbers' => $numbers,
            ]));
        } catch (ProviderUnavailableException $shut) {
            $pickup->update(['state' => DirectPickup::REFUSED, 'last_error' => mb_substr($shut->getMessage(), 0, 255)]);
            throw DirectRefusal::because('direct_errand_was_not_sent', $shut->getMessage());
        }
        $pickup->update(match (true) {
            $answer->ok() && $answer->text('data._id') !== null => ['state' => DirectPickup::MADE, 'remote_id' => $answer->text('data._id'), 'status_word' => $answer->text('data.state')],
            $answer->ok(), $answer->isUnknown() => ['last_error' => mb_substr((string) $answer->message, 0, 255)],
            default => ['state' => DirectPickup::REFUSED, 'last_error' => mb_substr((string) $answer->message, 0, 255)],
        });

        return $pickup->refresh();
    }

    /** Looks for a visit whose answer was lost, or for how one stands. It asks for no courier. */
    public function refresh(DirectPickup $pickup): void
    {
        $account = $this->companies->accountOrRefuse($pickup->direct_account_id);
        $answer = $this->client->ask($account->account(), BostaOperation::FindPickups, ['page' => 1, 'limit' => self::PLACES_ON_A_PAGE, 'businessLocationId' => $pickup->leaves_from]);
        $day = $pickup->wanted_on->format('Y-m-d');
        foreach ($answer->ok() ? $answer->rows('data.list') : [] as $row) {
            $isIt = $pickup->remote_id === null ? str_starts_with((string) CompanyAnswer::word($row['scheduledDate'] ?? null), $day) : ($row['_id'] ?? null) === $pickup->remote_id;
            if ($isIt && CompanyAnswer::word($row['_id'] ?? null) !== null) {
                $pickup->update(['state' => $pickup->state === DirectPickup::ASKED ? DirectPickup::MADE : $pickup->state, 'remote_id' => $row['_id'], 'status_word' => CompanyAnswer::word($row['state'] ?? null), 'last_error' => null]);

                return;
            }
        }
    }

    /** @throws DirectRefusal where it still stands */
    public function cancel(DirectPickup $pickup): void
    {
        $account = $this->companies->opened($pickup->direct_account_id, DirectSwitch::PickingUp);
        if ($pickup->state !== DirectPickup::MADE) {
            throw DirectRefusal::because('direct_waits_for_the_company');
        }
        $answer = $this->client->ask($account->account(), BostaOperation::DeletePickup, about: ['number' => (string) $pickup->remote_id]);
        if (!$answer->ok()) {
            throw DirectRefusal::because('direct_company_refused', (string) $answer->message);
        }
        $pickup->update(['state' => DirectPickup::CANCELLED]);
    }

    private function couriers(ProviderConfig $account): ProviderConfig
    {
        return $account->provider->code() === BostaAccounts::CODE && DirectAccounts::serviceOf($account) === DirectService::Shipping ? $account : throw DirectRefusal::because('direct_company_has_no_such_errand');
    }
}
