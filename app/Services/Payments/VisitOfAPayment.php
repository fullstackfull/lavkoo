<?php

namespace App\Services\Payments;

use App\Services\Advertising\AdEvents;
use App\Services\Analytics\EventRecorder;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\Request;
use Throwable;

/**
 * The visit a payment was started in (MKT-08), kept with the payment, so that the order it pays for is counted under the visitor who bought and under what
 * brought them to the shop.
 *
 * The order is written when the gateway reports back. That is a request of the gateway's own server, or a scheduled command, and neither knows the visitor:
 * the sale was counted under nobody's visit, or as a machine's, or was never written.
 */
#[Singleton]
final readonly class VisitOfAPayment
{
    /** The name in `payment_requests.additional_data`. */
    public const KEPT_WITH_A_PAYMENT_AS = 'visit';

    public function __construct(private EventRecorder $recorder)
    {
    }

    /** @return array<string, mixed> an empty visit for a visitor who does not want to be measured, and nothing where the shop measures nobody */
    public function toKeep(Request $request): array
    {
        try {
            $visit = $this->recorder->visitToKeep(request: $request);
        } catch (Throwable) {
            $visit = null;
        }

        return ($visit === null ? [] : [self::KEPT_WITH_A_PAYMENT_AS => $visit]) + app(AdEvents::class)->toKeepWithAPayment();
    }

    public function during(mixed $payment, Closure $callback): mixed
    {
        $kept = json_decode((string) ($payment['additional_data'] ?? ''), true) ?: [];

        return app(AdEvents::class)->duringThePayment(kept: $kept, callback: fn (): mixed => $this->duringTheVisit(visit: $kept[self::KEPT_WITH_A_PAYMENT_AS] ?? null, callback: $callback));
    }

    private function duringTheVisit(mixed $visit, Closure $callback): mixed
    {
        if (is_array($visit)) {
            return $this->recorder->duringTheVisit(kept: $visit, callback: $callback);
        }

        try {
            return $callback();
        } finally {
            // A request writes what it has queued at its end, and a command has none.
            if (app()->runningInConsole()) {
                $this->recorder->flush();
            }
        }
    }
}
