<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One decision of a shop on the terms of a discount it is asked to bear. Rows are only added: the last one on the same terms is the answer.
 *
 * @property int $id
 * @property int $seller_id
 * @property string $source
 * @property string|null $reference
 * @property string $terms_hash
 * @property array<string, mixed> $terms
 * @property string $who_pays
 * @property float $shop_percent
 * @property string $decision
 * @property string $decided_by_type
 * @property int|null $decided_by_id
 * @property string|null $decided_by_name
 * @property string $decided_through
 * @property \Illuminate\Support\Carbon $created_at
 */
class DiscountAgreement extends Model
{
    public const ACCEPTED = 'accepted';

    public const REFUSED = 'refused';

    public const ENDED = 'ended';

    protected $fillable = [
        'seller_id', 'source', 'reference', 'terms_hash', 'terms', 'who_pays', 'shop_percent',
        'decision', 'decided_by_type', 'decided_by_id', 'decided_by_name', 'decided_through',
    ];

    protected $casts = [
        'seller_id' => 'integer',
        'terms' => 'array',
        'shop_percent' => 'float',
        'decided_by_id' => 'integer',
    ];

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }
}
