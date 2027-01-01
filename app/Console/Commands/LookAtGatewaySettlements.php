<?php

namespace App\Console\Commands;

use App\Models\PaymentSettlementProfile;
use App\Services\Payments\Settlements\ClaimsOnPayments;
use App\Services\Payments\Settlements\MoneyOfTheEngine;
use App\Services\Payments\Settlements\SettlementSwitches;
use App\Services\Payments\Settlements\StatementsBesidePayments;
use Illuminate\Console\Command;

/** Writes down what the engine collected and gave back, lays every statement that came beside the payments it speaks of, and finds the payments whose day is past and nobody stated. It moves no money. */
class LookAtGatewaySettlements extends Command
{
    protected $signature = 'payments:settlements';

    protected $description = 'Lay the statements of the gateways beside their payments and find what is late or differs (moves no money)';

    public function handle(SettlementSwitches $switches, StatementsBesidePayments $statements, MoneyOfTheEngine $engine, ClaimsOnPayments $claims): int
    {
        if (!$switches->areKept()) {
            $this->warn('The settlements of the gateways are not kept in this shop. Nothing was read and nothing was written.');

            return self::SUCCESS;
        }

        $written = $engine->read();
        $open = $claims->look();
        $tied = PaymentSettlementProfile::query()->whereNotNull('statement_source_id')->distinct()->pluck('statement_source_id')
            ->sum(static fn (mixed $source): int => $statements->look((int) $source));
        $late = $statements->lookAtWhatIsLate();
        $this->info("{$written} payment(s) and refund(s) written down, {$tied} line(s) tied to a payment, {$late} payment(s) past their day without a statement, {$open} claim(s) on payments open.");

        return self::SUCCESS;
    }
}
