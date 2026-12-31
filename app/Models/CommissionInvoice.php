<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the platform charged a shop for its services in one settlement, as the paper the shop holds says it. Written once and never changed. */
class CommissionInvoice extends Model
{
    public const TABLE = 'legal_entity_commission_invoices';

    protected $table = self::TABLE;

    protected $guarded = ['*'];

    protected $casts = [
        'settlement_id' => 'integer',
        'seller_id' => 'integer',
        'issuer' => 'array',
        'recipient' => 'array',
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'allocated_at' => 'datetime',
    ];

    /** More commission went back to the shop than was charged, so the paper is a credit note. */
    public function isACreditNote(): bool
    {
        return (float) $this->total_amount < 0;
    }
}
