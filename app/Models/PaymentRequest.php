<?php

namespace App\Models;

use App\Services\Storefront\MarketOfAPayment;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentRequest extends Model
{
    use HasUuid;
    use HasFactory;

    protected $guarded = [];

    protected $table = 'payment_requests';

    protected static function booted(): void
    {
        static::creating(static fn (self $payment) => MarketOfAPayment::stamp(payment: $payment));
    }
}
