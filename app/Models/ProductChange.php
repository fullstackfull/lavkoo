<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a seller wants to be different on an approved product. It changes nothing of the product before it is accepted.
 *
 * @property int $id
 * @property int $product_id
 * @property int $seller_id
 * @property string $state
 * @property array<string, array<string, mixed>> $before the parts as they stood when it was sent
 * @property array<string, array<string, mixed>> $after the same parts as the seller wants them
 * @property string $source panel or app
 * @property string|null $reason why it was refused
 * @property int|null $decided_by
 * @property Carbon $sent_at
 * @property Carbon|null $decided_at
 * @property-read Product|null $product
 * @property-read Seller|null $seller
 */
class ProductChange extends Model
{
    public const WAITING = 'waiting';
    public const ACCEPTED = 'accepted';
    public const REFUSED = 'refused';
    public const WITHDRAWN = 'withdrawn';

    protected $fillable = ['product_id', 'seller_id', 'state', 'before', 'after', 'source', 'reason', 'decided_by', 'sent_at', 'decided_at'];

    protected $casts = ['product_id' => 'integer', 'seller_id' => 'integer', 'before' => 'array', 'after' => 'array', 'decided_by' => 'integer', 'sent_at' => 'datetime', 'decided_at' => 'datetime'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('state', self::WAITING);
    }

    /** @return list<string> the parts of the product it is about */
    public function parts(): array
    {
        return array_keys($this->after ?? []);
    }
}
