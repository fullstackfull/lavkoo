<?php

namespace App\Services\Fulfillment\Decision;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsDecision;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\Parcels\ParcelOfGoods;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The decision as it was made, kept with its parcel. A parcel that was booked keeps it for good, whatever the rules say later. */
final readonly class KeptDecisions
{
    /** How the name begins of what a shipment took out of a parcel. */
    public const OF_A_SHIPMENT = 'shipment-';

    public function __construct(private TablesOfTheShop $tables)
    {
    }

    /** Writes down what was decided now. One that was booked is left as it is, and is what comes back. */
    public function keep(int $orderId, ParcelOfGoods $parcel, WhoShips $answer, ?int $fulfillmentId = null): WhoShipsDecision
    {
        return DB::transaction(static function () use ($orderId, $parcel, $answer, $fulfillmentId): WhoShipsDecision {
            WhoShipsDecision::query()->insertOrIgnore([
                'order_id' => $orderId, 'parcel' => $parcel->key, 'outcome' => $answer->outcome->value, 'decision' => json_encode($answer->toArray()), 'goods' => json_encode($parcel->kept()),
                'channel' => $parcel->asked->seller->channel, 'decided_at' => now(),
            ]);
            $row = WhoShipsDecision::query()->where('order_id', $orderId)->where('parcel', $parcel->key)->lockForUpdate()->firstOrFail();
            if (self::isBooked($row)) {
                return $row;
            }
            $choice = $parcel->asked->choice;
            $isTheSame = $row->provider === $answer->chosen?->account->provider && $row->account_id === $answer->chosen?->account->id;
            $row->forceFill([
                'provider_fulfillment_id' => $fulfillmentId ?? $row->provider_fulfillment_id, 'outcome' => $answer->outcome, 'provider' => $answer->chosen?->account->provider,
                'account_id' => $answer->chosen?->account->id, 'service' => $answer->chosen?->service, 'rule_id' => $answer->chosen?->ruleId, 'version' => $answer->version,
                'decision' => $answer->toArray(), 'goods' => $parcel->kept(), 'choice' => $choice?->toArray(), 'chosen_by' => $choice?->by, 'chosen_by_role' => $choice?->roleOfWhoChose,
                'decided_at' => $isTheSame ? $row->decided_at : now(), 'checked_at' => now(), 'booked_at' => null,
            ])->save();

            return $row;
        });
    }

    /** @return Collection<string, WhoShipsDecision> what was decided for an order, by the name of the parcel */
    public function ofOrder(int $orderId, bool $isLocked = false): Collection
    {
        return $this->tables->has('who_ships_decisions')
            ? WhoShipsDecision::query()->where('order_id', $orderId)->orderBy('id')->when($isLocked, static fn ($rows) => $rows->lockForUpdate())->get()->keyBy('parcel')
            : new Collection();
    }

    /** What is no parcel of the order any more, because its goods were found in another place before anything was booked. @param list<string> $standing */
    public function forgetOthers(int $orderId, array $standing): void
    {
        WhoShipsDecision::query()->where('order_id', $orderId)->whereNull('booked_at')->whereNull('provider_fulfillment_id')->whereNotIn('parcel', $standing)->delete();
    }

    public function ofShipment(int $fulfillmentId): ?WhoShipsDecision
    {
        return $this->tables->has('who_ships_decisions') ? WhoShipsDecision::query()->where('provider_fulfillment_id', $fulfillmentId)->orderByDesc('id')->first() : null;
    }

    /** From here on nothing about it changes. Called in the transaction that claims the booking, before anything leaves. */
    public function noteBooked(WhoShipsDecision $decision): void
    {
        $decision->forceFill(['booked_at' => now()])->save();
    }

    /** A booking that certainly never came about, or whose cancelling is confirmed, binds nobody any more. One whose answer is not known does. */
    public static function isBooked(WhoShipsDecision $decision): bool
    {
        if ($decision->booked_at === null) {
            return false;
        }
        $status = FulfillmentStatus::tryFrom((string) ProviderFulfillment::query()->whereKey($decision->provider_fulfillment_id)->toBase()->value('status'));

        return $status === null || !($status->isCancellableLocally() || $status === FulfillmentStatus::Cancelled);
    }

    /** @return list<int> the products of an order that a company was chosen for, so that no other answer is asked about their carrier */
    public function productsGiven(int $orderId): array
    {
        return $this->ofOrder($orderId)->where('outcome', WhoShipsOutcome::Chosen)->flatMap(static fn (WhoShipsDecision $row): array => array_column($row->goods['lines'] ?? [], 'product'))->unique()->values()->all();
    }

    /** How many parcels of today a rule gave to an account, by the clock of the shop, without the one that is asked about. */
    public function givenToday(AccountOfACompany $account, int $ruleId, ParcelAsked $parcel): int
    {
        if (!$this->tables->has('who_ships_decisions')) {
            return 0;
        }
        $day = ($parcel->at ?? now())->copy()->setTimezone($parcel->clock ?? config('app.timezone'));
        $zone = config('app.timezone');

        return WhoShipsDecision::query()
            ->where(['provider' => $account->provider, 'account_id' => $account->id, 'rule_id' => $ruleId])
            ->whereBetween('decided_at', [$day->copy()->startOfDay()->setTimezone($zone), $day->copy()->endOfDay()->setTimezone($zone)])
            ->get(['order_id', 'parcel'])
            ->reject(static fn (WhoShipsDecision $row): bool => self::reference($row->order_id, $row->parcel) === $parcel->reference)
            ->count();
    }

    public static function reference(int $orderId, string $parcel): string
    {
        return $orderId . ':' . $parcel;
    }
}
