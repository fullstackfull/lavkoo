<?php

namespace App\Models;

use App\Models\Concerns\StandsOnAnApprovedPaper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company is named the seller of a market that is not its own country, from a day, by a person, on a paper. Orders already sold keep the company they
 * were stamped with.
 *
 * @property int $company_id
 * @property string $market
 */
class PaymentSellerAppointment extends Model
{
    use StandsOnAnApprovedPaper;

    protected $table = 'payment_seller_appointments';

    protected $guarded = ['id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'company_id');
    }
}
