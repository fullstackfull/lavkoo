<?php

namespace App\Models;

use App\Services\Payments\Engine\Data\GatewayAbility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a provider can do in one country, written by one person and waiting for another.
 *
 * @property int $id
 * @property string $gateway
 * @property string $country_code
 * @property int $based_on
 * @property int|null $written_by
 * @property Carbon|null $decided_at
 */
class PaymentCountryProposal extends Model
{
    protected $fillable = ['gateway', 'country_code', 'region', 'based_on', 'said', 'written_by', 'decided_by', 'decided_at', 'is_approved'];

    protected $casts = ['based_on' => 'integer', 'said' => 'array', 'written_by' => 'integer', 'decided_by' => 'integer', 'decided_at' => 'datetime', 'is_approved' => 'boolean'];

    /** @param Builder<self> $query */
    public function scopeThatWait(Builder $query): void
    {
        $query->whereNull('decided_at');
    }

    public function toAbility(): GatewayAbility
    {
        return new GatewayAbility(...['gateway' => $this->gateway, 'country' => $this->country_code, 'region' => $this->region ?: null] + $this->said);
    }
}
