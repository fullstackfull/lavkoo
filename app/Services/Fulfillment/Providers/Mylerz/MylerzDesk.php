<?php

namespace App\Services\Fulfillment\Providers\Mylerz;

use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectFile;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\OwnGoods\BookingsByHand;
use App\Services\Fulfillment\Providers\Direct\DirectFileDesk;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\SheetsOfACarrier;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Mylerz worked with by hand: a file of parcels for a person to look through and enter at the company, and the files that person brings back. */
class MylerzDesk
{
    /** Our own columns. The company's template was not found in public; once it is given, this list is written after it. */
    public const COLUMNS = ['reference', 'order_number', 'customer', 'phone', 'region', 'city', 'district', 'address', 'content', 'pieces', 'weight_kg', 'cash_to_collect', 'currency', 'value'];

    public function __construct(private readonly DirectFileDesk $files, private readonly BookingsByHand $byHand)
    {
    }

    /** Parcels that were planned and have no waybill yet. @return Collection<int, DirectParcel> */
    public function waiting(MylerzAccount $account): Collection
    {
        return self::without($account, FulfillmentStatus::cancellableLocallyValues());
    }

    /** Parcels somebody has in a file already, and whose number is not here yet. @return Collection<int, DirectParcel> */
    public function inHand(MylerzAccount $account): Collection
    {
        return self::without($account, [FulfillmentStatus::ReconcilePending->value]);
    }

    /**
     * Writes them in a file, each once: whoever gets the file may enter them at the company from then on. What may not go waits, with its reason. It holds names, telephones and addresses, so whoever calls this puts it where only the person who asked can fetch it, and removes it.
     *
     * @param bool $isLost the last file was lost: what stands in it is written once more, and nothing else
     * @return int how many parcels are in it
     */
    public function write(MylerzAccount $account, string $path, bool $isLost = false): int
    {
        if (!$account->writesAFileForReview()) {
            throw DirectRefusal::because('direct_this_ability_is_closed');
        }

        return DB::transaction(function () use ($account, $path, $isLost): int {
            $parcels = $isLost ? $this->inHand($account) : $this->waiting($account)->filter(fn (DirectParcel $parcel): bool => $this->byHand->give($parcel->provider_fulfillment_id) !== null);
            $rows = $parcels->map(static fn (DirectParcel $parcel): array => self::rowOf($parcel->load('fulfillment')))->values()->all();
            SheetsOfACarrier::write($path, self::COLUMNS, $rows);

            return count($rows);
        });
    }

    public function look(MylerzAccount $account, string $kind, string $path, string $name, ?int $by = null): DirectFile
    {
        $account->mustBeInRole(CarrierRole::Tracking);

        return $this->files->look($account->config, $kind, $path, $name, $by);
    }

    public function take(MylerzAccount $account, DirectFile $file, ?int $by = null): int
    {
        $account->mustBeInRole(CarrierRole::Tracking);

        return $this->files->take($file, $account->config, $by);
    }

    /** @param list<string> $statuses @return Collection<int, DirectParcel> */
    private static function without(MylerzAccount $account, array $statuses): Collection
    {
        return DirectParcel::with('fulfillment')->where('provider', MylerzAccount::CODE)->where('account_id', $account->config->accountId)->whereNull('waybill_number')
            ->whereHas('fulfillment', static fn ($shipment) => $shipment->whereIn('status', $statuses))->orderBy('id')->get();
    }

    /** @return list<string> */
    private static function rowOf(DirectParcel $parcel): array
    {
        $order = Order::findOrFail($parcel->order_id);
        $address = OtoOrderBody::addressOf($order);
        $shipment = $parcel->fulfillment;
        $money = static fn (float $amount): string => number_format($amount, $shipment->money_decimals, '.', '');

        return [
            $parcel->reference, (string) $parcel->order_id, AddressSnapshot::plain($address, 'contact_person_name'), (string) OtoOrderBody::mobileOf($order, $parcel->destination_country),
            (string) $parcel->state_word, $parcel->city_word, (string) AddressSnapshot::district($address), AddressSnapshot::streetLine($address),
            $parcel->goods()->map(static fn (object $unit): string => $unit->quantity . ' x ' . $unit->title)->implode(', '), (string) $parcel->boxes, (string) $parcel->weight_kg,
            $money((float) $shipment->cod_amount), (string) $shipment->currency, $money((float) $shipment->items_total),
        ];
    }
}
