<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Models\ChannelStatement;
use App\Models\ChannelStatementLine;
use App\Models\SalesChannelAccount;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\SourceKind;
use App\Services\OperationalCosts\Support\Money;
use App\Services\SalesChannels\ChannelConnectorRegistry;
use App\Services\SalesChannels\Contracts\ReadsFinances;
use App\Services\SalesChannels\Data\RemoteFinancialEntry;
use App\Services\SalesChannels\Finance\ChannelFeeImporter;
use Carbon\CarbonImmutable;

/**
 * Hands the fees of an approved statement to the ledger of the running costs, which is the only place a cost is worked out.
 *
 * Only for an account whose channel has no interface that brings its fees: where it has one the interface is the one source, and the statement is laid beside it
 * and adds nothing. The real fees of a payment gateway are settled against their estimate by the payments part, so none is handed over from here. The tax of a fee is not handed over, because whether it can be claimed back is a decision of tax and not of this code.
 */
final class FeesForTheCosts
{
    public function __construct(private readonly ChannelMoney $switches, private readonly ChannelFeeImporter $importer, private readonly ChannelConnectorRegistry $connectors)
    {
    }

    /** Whether the interface of the channel brings the fees of this account by itself. */
    public function comeByInterface(?SalesChannelAccount $account): bool
    {
        return $account !== null && $this->connectors->supports($account, ReadsFinances::class);
    }

    public function post(ChannelStatement $statement): int
    {
        $source = $statement->source;
        $account = $source->account;
        if (!$this->switches->tellsTheCosts() || $source->kind === SourceKind::Gateway->value || $account === null || $this->comeByInterface($account)) {
            return 0;
        }

        $entries = [];
        foreach ($statement->lines()->inForce()->whereNotNull('kind')->orderBy('id')->get() as $line) {
            $component = $line->kind->costComponent(SourceKind::from($source->kind));
            if ($component === null) {
                continue;
            }
            $entries[] = new RemoteFinancialEntry(
                identity: hash('sha256', 'statement-line|' . $line->in_force),
                category: in_array($line->kind, [MovementKind::Penalty, MovementKind::Reimbursement], true) ? RemoteFinancialEntry::ADJUSTMENT : RemoteFinancialEntry::FEE,
                component: $component,
                amount: Money::of($line->amount)->negated(),
                currency: $line->currency,
                orderId: $line->order_reference,
                packageId: $line->package_reference,
                lineId: null,
                sku: $line->sku,
                postedAt: CarbonImmutable::parse($line->happened_on ?? $statement->period_until ?? $statement->created_at),
                rawType: $line->label,
                meta: ['settlement_id' => $statement->number, 'kind' => $line->kind->value, 'source' => 'channel_statement', 'statement' => $statement->id, 'line' => $line->line],
            );
        }

        return $this->importer->import(account: $account, entries: $entries, source: ChannelFeeImporter::SOURCE_MANUAL)['costs_recorded'];
    }
}
