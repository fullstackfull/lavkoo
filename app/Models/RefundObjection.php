<?php

namespace App\Models;

use App\Traits\StorageTrait;
use Illuminate\Database\Eloquent\Model;

/** What a customer said against a refusal, or against a shop that did not answer, and what the shop said to that. One for a request. */
class RefundObjection extends Model
{
    use StorageTrait;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    protected $fillable = ['refund_request_id', 'order_id', 'against', 'message', 'images', 'shop_answer', 'shop_images', 'shop_answered_at', 'state', 'closed_at'];

    protected $casts = [
        'refund_request_id' => 'integer', 'order_id' => 'integer', 'images' => 'array', 'shop_images' => 'array', 'shop_answered_at' => 'datetime', 'closed_at' => 'datetime',
    ];

    /** @return list<array{key: string, path: ?string, status: int}> */
    public function picturesOf(string $side): array
    {
        return array_map(fn (array $image): array => $this->storageLink('refund', $image['image_name'], $image['storage'] ?? 'public'), $side === 'shop' ? $this->shop_images ?? [] : $this->images ?? []);
    }
}
