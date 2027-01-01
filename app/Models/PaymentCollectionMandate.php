<?php

namespace App\Models;

use App\Models\Concerns\StandsOnAnApprovedPaper;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The owner of an account collects for another company in one market. In force only while it is approved and the provider has said that it allows it.
 *
 * @property int $account_id
 * @property int $selling_company_id
 * @property string $market
 * @property string|null $provider_confirmation
 */
class PaymentCollectionMandate extends Model
{
    use StandsOnAnApprovedPaper;

    protected $table = 'payment_collection_mandates';

    protected $guarded = ['id'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentGatewayAccount::class, 'account_id');
    }

    /** @param Builder<self> $query */
    public function scopeThatCollectAt(Builder $query, DateTimeInterface $moment): void
    {
        $query->inForceAt($moment)->whereNotNull('provider_confirmation')->where('provider_confirmation', '<>', '');
    }
}
