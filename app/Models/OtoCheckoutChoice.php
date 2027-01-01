<?php

namespace App\Models;

use App\Services\Fulfillment\Providers\Oto\OtoOffer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The way of delivery a customer took. It is a wish about the service and never a price.
 *
 * @property int $oto_account_id
 * @property int $delivery_option_id
 * @property string $option_name
 * @property Carbon|null $slot_day
 * @property string|null $slot_from
 * @property string|null $slot_to
 */
class OtoCheckoutChoice extends Model
{
    protected $table = 'oto_checkout_choices';

    protected $guarded = ['id'];

    protected $casts = ['order_id' => 'integer', 'oto_account_id' => 'integer', 'delivery_option_id' => 'integer', 'promised_on' => 'date', 'slot_day' => 'date'];

    /** The same service among what is offered now. Its number at OTO may have changed meanwhile; the carrier, the service and whose contract it is may not. @param list<OtoOffer> $offers */
    public function among(array $offers): ?OtoOffer
    {
        $same = array_values(array_filter($offers, fn (OtoOffer $offer): bool => [$offer->carrier, $offer->service, $offer->delivery, $offer->contract]
            === [$this->carrier_code, $this->service_kind, $this->delivery_kind, $this->contract]));

        return collect($same)->firstWhere('optionId', $this->delivery_option_id) ?? (count($same) === 1 ? $same[0] : null);
    }

    public function slot(): ?string
    {
        return $this->slot_day === null ? null : "{$this->slot_day->format('Y-m-d')} {$this->slot_from}-{$this->slot_to}";
    }
}
