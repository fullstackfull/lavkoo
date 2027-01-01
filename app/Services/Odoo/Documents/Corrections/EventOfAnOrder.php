<?php

namespace App\Services\Odoo\Documents\Corrections;

use App\Services\Odoo\Data\ShopEvent;
use Illuminate\Support\Facades\DB;

/** The order an event is about: the order itself, its cancellation, or one refund of it. */
final class EventOfAnOrder
{
    public static function orderOf(ShopEvent $event): ?int
    {
        $id = match ($event->of->type) {
            'order', 'cancellation' => $event->of->id,
            'refund' => DB::table('refund_requests')->where('id', $event->of->id)->value('order_id'),
            default => null,
        };

        return is_numeric($id) ? (int) $id : null;
    }
}
