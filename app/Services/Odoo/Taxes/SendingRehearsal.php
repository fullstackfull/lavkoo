<?php

namespace App\Services\Odoo\Taxes;

use App\Models\LegalEntity;
use App\Models\OdooTaxRegistration;
use App\Models\OdooTaxSendingSetting;
use Illuminate\Support\Carbon;

/**
 * Says what a company would still lack before its documents could be sent to a tax authority. It builds no official document, holds no key and has no
 * address to send to: the door to an authority does not exist here, and this only names what a person would have to settle first.
 */
class SendingRehearsal
{
    /** Who would send: nobody yet, or Odoo, which has its own work for some countries. The shop never does. */
    public const BY_NOBODY = 'nobody';
    public const BY_ODOO = 'odoo';
    public const SENDERS = [self::BY_NOBODY, self::BY_ODOO];

    public function __construct(private readonly TaxSwitches $switches)
    {
    }

    /** @return list<string>|null names of words for what is missing; null when rehearsing is off for the company */
    public function tryOut(LegalEntity $entity): ?array
    {
        if (!$this->switches->isOn(TaxSwitches::REHEARSE, $entity->id)) {
            return null;
        }
        $setting = OdooTaxSendingSetting::query()->firstOrNew(['legal_entity_id' => $entity->id, 'country' => $entity->country], ['sent_by' => self::BY_NOBODY]);
        $isRegistered = OdooTaxRegistration::query()
            ->where(['legal_entity_id' => $entity->id, 'country' => $entity->country, 'state' => 'registered'])
            ->whereNotNull('confirmed_at')
            ->whereDate('begins_on', '<=', Carbon::today())
            ->where(static fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', Carbon::today()))
            ->get()
            ->contains(static fn (OdooTaxRegistration $registration): bool => filled($registration->number));

        $missing = array_keys(array_filter([
            'tax_sending_no_registration' => !$isRegistered,
            'tax_sending_no_name' => blank($entity->legal_name),
            'tax_sending_no_address' => blank($entity->address),
            'tax_sending_no_series' => blank($entity->invoice_series_key),
            'tax_sending_no_source' => blank($setting->source_url),
            'tax_sending_no_day' => $setting->duty_begins_on === null,
            'tax_sending_no_sender' => $setting->sent_by === self::BY_NOBODY,
            'tax_sending_no_language' => blank($setting->document_language) || blank($setting->document_currency),
        ]));
        $setting->fill(['last_trial' => ['missing' => $missing, 'sent' => false], 'tried_at' => now()])->save();

        return $missing;
    }
}
