<?php

namespace App\Services\Odoo\Documents\Corrections;

use App\Enums\Payments\RefundState;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Data\GivenMoney;
use App\Services\Refund\GivenBack;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the engine of payments was asked to give back, each under the one name it has in the shop: the refund or the cancellation that was decided, or its own. */
class RefundsOfTheEngine
{
    /** Nothing was sent for these, and nothing will be. */
    private const NEVER_LEFT = [RefundState::REFUSED->value, RefundState::CLAIMED->value];

    private const LEFT = [RefundState::GIVEN_BACK->value, RefundState::BY_HAND->value];

    /**
     * @param list<string> $payments ids of `payment_requests`
     * @return Collection<int, object{id: string, payment: string, order_id: ?int, amount: string, currency: string, state: string, way: ?string, done_at: ?string, updated_at: ?string, decided: ?GivenBack}>
     */
    public function of(array $payments): Collection
    {
        return $payments === [] || !$this->areKept() ? collect() : $this->rows()->whereIn('payment_attempts.payment_request_id', $payments)->get()->map(self::named(...));
    }

    /** The name its money has in Odoo. */
    public function nameOf(string $id): ?LocalRef
    {
        $refund = $this->areKept() ? $this->rows()->where('payment_attempt_refunds.id', $id)->first() : null;
        if ($refund === null) {
            return null;
        }
        $decided = self::named($refund)->decided;

        return $decided === null ? new LocalRef(type: GivenMoney::BY_THE_GATEWAY, id: $id) : new LocalRef(type: $decided->type, id: (string) $decided->id);
    }

    public static function mayHaveLeft(object $refund): bool
    {
        return !in_array($refund->state, self::NEVER_LEFT, true);
    }

    public static function hasLeft(object $refund): bool
    {
        return in_array($refund->state, self::LEFT, true);
    }

    /** A person gave it back, on the page of the gateway or in another way. Nothing says which. */
    public static function wasByHand(object $refund): bool
    {
        return $refund->state === RefundState::BY_HAND->value;
    }

    private function areKept(): bool
    {
        return Schema::hasTable('payment_attempt_refunds') && Schema::hasTable('payment_attempts');
    }

    private function rows(): Builder
    {
        return DB::table('payment_attempt_refunds')
            ->join('payment_attempts', 'payment_attempts.id', '=', 'payment_attempt_refunds.attempt_id')
            ->leftJoin('payment_requests', 'payment_requests.id', '=', 'payment_attempts.payment_request_id')
            ->orderBy('payment_attempt_refunds.created_at')->orderBy('payment_attempt_refunds.id')
            ->select([
                'payment_attempt_refunds.id', 'payment_attempt_refunds.order_id', 'payment_attempt_refunds.refund_request_id', 'payment_attempt_refunds.asked_as', 'payment_attempt_refunds.amount',
                'payment_attempt_refunds.currency', 'payment_attempt_refunds.state', 'payment_attempt_refunds.heard_at as done_at', 'payment_attempt_refunds.updated_at',
                'payment_attempts.payment_request_id as payment', 'payment_requests.payment_method as way',
            ]);
    }

    private static function named(object $refund): object
    {
        $refund->decided = $refund->refund_request_id === null ? GivenBack::askedAs(name: $refund->asked_as) : GivenBack::byTheDesk(refundRequestId: $refund->refund_request_id);

        return $refund;
    }
}
