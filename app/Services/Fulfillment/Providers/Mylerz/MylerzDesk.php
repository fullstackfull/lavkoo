<?php

namespace App\Services\Fulfillment\Providers\Mylerz;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectFile;
use App\Models\DirectParcel;
use App\Models\DirectParcelUnit;
use App\Models\Order;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Providers\Direct\DirectFileDesk;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\SheetsOfACarrier;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;
use Illuminate\Database\Eloquent\Collection;

/** Mylerz worked with by hand: a file of parcels for a person to look through and enter at the company, and the files that person brings back. */
class MylerzDesk
{
    /** Our own columns. The company's template was not found in public; once it is given, this list is written after it. */
    public const COLUMNS = ['reference', 'order_number', 'customer', 'phone', 'region', 'city', 'district', 'address', 'content', 'pieces', 'weight_kg', 'cash_to_collect', 'currency', 'value'];

    public function __construct(private readonly DirectFileDesk $files)
    {
    }

    /** Parcels that were planned and have no waybill yet. @return Collection<int, DirectParcel> */
    public function waiting(MylerzAccount $account): Collection
    {
        return DirectParcel::with(['units', 'fulfillment'])->where('provider', MylerzAccount::CODE)->where('account_id', $account->config->accountId)->whereNull('waybill_number')
            ->whereHas('fulfillment', static fn ($shipment) => $shipment->whereNotIn('status', [FulfillmentStatus::Cancelled->value]))->orderBy('id')->get();
    }

    /**
     * Writes them in a file. It holds names, telephones and addresses, so whoever calls this puts it where only the person who asked can fetch it, and removes it.
     *
     * @return int how many parcels are in it
     */
    public function write(MylerzAccount $account, string $path): int
    {
        if (!$account->isOpen(MylerzSwitch::FileForReview)) {
            throw DirectRefusal::because('direct_this_ability_is_closed');
        }
        $rows = $this->waiting($account)->map($this->rowOf(...))->values()->all();
        SheetsOfACarrier::write($path, self::COLUMNS, $rows);

        return count($rows);
    }

    public function look(MylerzAccount $account, string $kind, string $path, string $name, ?int $by = null): DirectFile
    {
        $this->refuseWhatIsShut($account, $kind);

        return $this->files->look($account->config, $kind, $path, $name, $by);
    }

    public function take(MylerzAccount $account, DirectFile $file, ?int $by = null): int
    {
        $this->refuseWhatIsShut($account, $file->kind);

        return $this->files->take($file, $account->config, $by);
    }

    private function refuseWhatIsShut(MylerzAccount $account, string $kind): void
    {
        if (!$account->isOpen($kind === DirectFileDesk::STATEMENT ? MylerzSwitch::ReadingStatements : MylerzSwitch::ReadingFiles)) {
            throw DirectRefusal::because('direct_this_ability_is_closed');
        }
    }

    /** @return list<string> */
    private function rowOf(DirectParcel $parcel): array
    {
        $order = Order::findOrFail($parcel->order_id);
        $address = OtoOrderBody::addressOf($order);
        $shipment = $parcel->fulfillment;
        $money = static fn (float $amount): string => number_format($amount, $shipment->money_decimals, '.', '');

        return [
            $parcel->reference, (string) $parcel->order_id, AddressSnapshot::plain($address, 'contact_person_name'), (string) OtoOrderBody::mobileOf($order, $parcel->destination_country),
            (string) $parcel->state_word, $parcel->city_word, (string) AddressSnapshot::district($address), AddressSnapshot::streetLine($address),
            $parcel->units->map(static fn (DirectParcelUnit $unit): string => $unit->quantity . ' x ' . $unit->title)->implode(', '), (string) $parcel->boxes, (string) $parcel->weight_kg,
            $money((float) $shipment->cod_amount), (string) $shipment->currency, $money((float) $shipment->items_total),
        ];
    }
}
