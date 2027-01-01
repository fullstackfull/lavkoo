<?php

namespace App\Models;

use App\Enums\Fulfillment\CarrierEnvironment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One account at a company for shipping. Its keys are sealed in `credentials` and never leave through an array, a page or a log.
 *
 * @property int $id
 * @property string $provider
 * @property string $name
 * @property string $branch
 * @property string $country
 * @property CarrierEnvironment $environment
 * @property bool $enabled
 * @property string|null $storefront_country
 * @property int|null $legal_entity_id
 * @property string|null $contract_number
 * @property Carbon|null $contract_from
 * @property Carbon|null $contract_until
 * @property string $public_key
 * @property string|null $credentials
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $stopped_at
 */
class CarrierAccount extends Model
{
    /**
     * Numbers begin here, above every number `integration_settings` will ever give. A company may have accounts of both kinds, and a shipment keeps one
     * number: it has to mean one account.
     */
    public const FIRST_NUMBER = 1_000_001;

    /** What a person fills in beside the keys, the switches and the settings of the connector. */
    public const FACTS = [
        'name', 'storefront_country', 'legal_entity_id', 'merchant_number', 'contract_number', 'contract_version', 'contract_from', 'contract_until', 'plan',
        'catalogue_currency', 'parcel_currency', 'cash_currency', 'settlement_currency',
    ];

    protected $table = 'carrier_accounts';

    protected $fillable = [
        'provider', 'branch', 'country', 'environment', 'enabled', 'public_key', 'settings', 'checked_at', 'check_passed', 'check_said',
        'contract_proof', 'contract_proved_at', 'contract_proved_by', 'stopped_at', 'stopped_by', 'stopped_because', ...self::FACTS,
    ];

    protected $hidden = ['credentials'];

    protected $casts = [
        'environment' => CarrierEnvironment::class,
        'enabled' => 'boolean',
        'legal_entity_id' => 'integer',
        'settings' => 'array',
        'check_passed' => 'boolean',
        'checked_at' => 'datetime',
        'contract_from' => 'date',
        'contract_until' => 'date',
        'contract_proved_at' => 'datetime',
        'stopped_at' => 'datetime',
    ];

    public function scopeOfProvider(Builder $query, string $provider): Builder
    {
        return $query->where('provider', $provider);
    }

    public function isStopped(): bool
    {
        return $this->stopped_at !== null;
    }

    /** Is today within the days the contract is written for? Days nobody wrote down do not end it. */
    public function isWithinItsContract(): bool
    {
        return !$this->contract_from?->isFuture() && !$this->contract_until?->copy()->endOfDay()->isPast();
    }
}
