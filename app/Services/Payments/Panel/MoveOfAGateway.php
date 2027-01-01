<?php

namespace App\Services\Payments\Panel;

use App\Services\AuditLogger;
use App\Services\Payments\Engine\Compare\Comparison;
use App\Services\Payments\Engine\Compare\ComparesTheChoices;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Move\MoveAsked;
use App\Services\Payments\Engine\Move\MovePlan;
use App\Services\Payments\Engine\Move\MovesAGateway;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Takes a gateway of one market from its old settings to the new ones, after what would change was shown, and back. The engine does it; this asks and writes it down. */
final class MoveOfAGateway
{
    public function __construct(
        private readonly MovesAGateway $moves,
        private readonly ComparesTheChoices $compares,
        private readonly RoutesPayments $router,
        private readonly AuditLogger $audit,
    ) {
    }

    public function isMoved(string $gateway, string $market): bool
    {
        return $this->router->governs(gateway: $gateway, market: $market);
    }

    public function plan(MoveAsked $asked): MovePlan
    {
        return $this->moves->plan(asked: $asked);
    }

    /** @return list<string> what a customer would be offered otherwise than today, each thing once */
    public function differences(MoveAsked $asked, MovePlan $plan): array
    {
        if ($plan->isMoved || $plan->problems !== [] || $plan->currency === null) {
            return [];
        }
        $comparisons = $this->compares->asIfMoved(asked: $asked, contexts: $this->compares->invented(market: $plan->market, company: $plan->company, currency: $plan->currency));

        return collect($comparisons)->flatMap(static fn (Comparison $one): array => $one->differences()[$plan->gateway] ?? [])->unique()->values()->all();
    }

    /** @throws DomainException */
    public function move(MoveAsked $asked, int $adminId): void
    {
        DB::transaction(function () use ($asked, $adminId): void {
            $move = $this->moves->move(asked: $asked, by: $adminId);
            $this->record(action: 'payments.gateway_moved', gateway: $move->gateway, market: $move->market, wasMoved: false);
        });
    }

    /** @throws DomainException */
    public function takeBack(string $gateway, string $market, int $adminId): void
    {
        DB::transaction(function () use ($gateway, $market, $adminId): void {
            $move = $this->moves->takeBack(gateway: $gateway, market: $market, by: $adminId);
            $this->record(action: 'payments.gateway_taken_back', gateway: $move->gateway, market: $move->market, wasMoved: true);
        });
    }

    private function record(string $action, string $gateway, string $market, bool $wasMoved): void
    {
        $this->audit->record(action: $action, subject: ['type' => 'payment_gateway', 'id' => $gateway], before: ['new_settings' => $wasMoved], after: ['new_settings' => !$wasMoved], country: $market);
    }
}
