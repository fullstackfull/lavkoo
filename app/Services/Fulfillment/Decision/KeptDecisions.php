<?php

namespace App\Services\Fulfillment\Decision;

use App\Models\WhoShipsDecision;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Support\Facades\DB;

/** The decision as it was made, kept with its parcel. A parcel that was booked keeps it for good, whatever the rules say later. */
final readonly class KeptDecisions
{
    public function __construct(private TablesOfTheShop $tables)
    {
    }

    /**
     * @param string $parcel what tells this parcel from the others of its order, the same each time it is asked
     * @return WhoShips what counts from now on: the earlier one where the parcel was booked by it
     */
    public function keep(int $orderId, string $parcel, WhoShips $answer, ?ManualChoice $choice = null, ?int $fulfillmentId = null): WhoShips
    {
        return DB::transaction(static function () use ($orderId, $parcel, $answer, $choice, $fulfillmentId): WhoShips {
            WhoShipsDecision::query()->insertOrIgnore([
                'order_id' => $orderId, 'parcel' => $parcel, 'outcome' => $answer->outcome->value, 'decision' => json_encode($answer->toArray()), 'decided_at' => now(),
            ]);
            $row = WhoShipsDecision::query()->where('order_id', $orderId)->where('parcel', $parcel)->lockForUpdate()->firstOrFail();
            if ($row->booked_at !== null) {
                return WhoShips::fromArray($row->decision);
            }
            $isTheSame = $row->provider === $answer->chosen?->account->provider && $row->account_id === $answer->chosen?->account->id;
            $row->forceFill([
                'provider_fulfillment_id' => $fulfillmentId ?? $row->provider_fulfillment_id, 'outcome' => $answer->outcome, 'provider' => $answer->chosen?->account->provider,
                'account_id' => $answer->chosen?->account->id, 'service' => $answer->chosen?->service, 'rule_id' => $answer->chosen?->ruleId, 'version' => $answer->version,
                'decision' => $answer->toArray(), 'chosen_by' => $choice?->by, 'chosen_by_role' => $choice?->roleOfWhoChose,
                'decided_at' => $isTheSame ? $row->decided_at : now(), 'checked_at' => now(),
            ])->save();

            return $answer;
        });
    }

    public function of(int $orderId, string $parcel): ?WhoShipsDecision
    {
        return $this->tables->has('who_ships_decisions') ? WhoShipsDecision::query()->where('order_id', $orderId)->where('parcel', $parcel)->first() : null;
    }

    public function ofShipment(int $fulfillmentId): ?WhoShipsDecision
    {
        return $this->tables->has('who_ships_decisions') ? WhoShipsDecision::query()->where('provider_fulfillment_id', $fulfillmentId)->orderByDesc('id')->first() : null;
    }

    /** From here on nothing about it changes. Called in the transaction that claims the booking, before anything leaves. */
    public function noteBooked(WhoShipsDecision $decision): void
    {
        WhoShipsDecision::query()->whereKey($decision->id)->whereNull('booked_at')->update(['booked_at' => now()]);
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
