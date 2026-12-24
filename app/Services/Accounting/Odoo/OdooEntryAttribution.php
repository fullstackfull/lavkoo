<?php

namespace App\Services\Accounting\Odoo;

use App\Models\LegalEntity;
use App\Models\OperationalCostEntry;
use App\Models\SalesChannelAccount;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Support\Facades\Schema;

/**
 * Whose books a fact belongs in (H2-10): the selling company of the channel account that produced it.
 *
 * A cost entry, a channel order and a statement row all name an `account_id`, and a channel account now names the company it sells for
 * (H2-06). So the attribution is a DERIVATION and no table gains a company column for it -- which matters, because a second record of the
 * same fact can disagree with the first. The one place it is frozen is the Odoo queue row, at the moment it is queued, so that a later change
 * to the account cannot move an entry that is already in somebody's books.
 *
 * Null -- "no company was named" -- for a fact of the platform's own making, a fact of an account that names no company, and every fact on
 * every installation while legal entities are off. Such a fact goes to the platform-wide Odoo connection, which is what every fact did
 * before this existed.
 *
 * It reads the account with the QUERY BUILDER and not the model, for the reason the staff scopes make necessary: `SalesChannelAccount`
 * carries a country scope, so an account outside a restricted employee's markets reads as nothing through the model and the attribution
 * would silently become "no company" on exactly the screens where somebody is looking at another market's figures.
 */
final class OdooEntryAttribution
{
    public function __construct(private readonly LegalEntityRegistry $registry)
    {
    }

    /** The company whose books a cost entry belongs in. */
    public function ofCostEntry(OperationalCostEntry $entry): ?LegalEntity
    {
        return $this->ofAccount($entry->account_id);
    }

    /** The company whose books anything an account produced belongs in: a channel order, a statement row, a settled fee. */
    public function ofAccount(int|string|null $accountId): ?LegalEntity
    {
        if ($accountId === null || $accountId === '' || !$this->isRecorded()) {
            return null;
        }

        $named = SalesChannelAccount::query()
            ->withoutGlobalScopes()
            ->whereKey($accountId)
            ->value(LegalEntityRegistry::COLUMN);

        return $named === null ? null : $this->registry->byId($named);
    }

    /**
     * The accounts whose facts belong in a company's books: the other way round from `ofAccount()`, for a report that has to add up one company's
     * facts and nobody else's.
     *
     * @return list<int>
     */
    public function accountsOf(int $entityId): array
    {
        return SalesChannelAccount::query()
            ->withoutGlobalScopes()
            ->where(LegalEntityRegistry::COLUMN, $entityId)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    /** Whether a company can be named at all: the registry is on, migrated, and the account table carries the column. */
    public function isRecorded(): bool
    {
        return $this->registry->isEnabled()
            && $this->registry->isMigrated()
            && Schema::hasColumn('sales_channel_accounts', LegalEntityRegistry::COLUMN);
    }

    /** Whether the Odoo queue carries the company a row is attributed to yet. */
    public function queueRecordsIt(): bool
    {
        return Schema::hasColumn('odoo_posting_queue', LegalEntityRegistry::COLUMN);
    }
}
