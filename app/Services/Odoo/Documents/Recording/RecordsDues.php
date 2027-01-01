<?php

namespace App\Services\Odoo\Documents\Recording;

use App\Enums\Odoo\OdooDomain;
use App\Models\CommissionInvoice;
use App\Models\Profile\ProfileStatement;
use App\Models\VendorLedgerEntry;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Dues\DuesOfTheShop;
use App\Services\Odoo\Documents\Payments\TellsTopUps;
use App\Services\Odoo\Engine\Installation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notes the settlements, payouts and top-ups that were finished since a moment. The books they stand in are written in one statement for many rows, past the models, so they are
 * looked over and not listened to. Each is noted once, however often it is seen.
 */
class RecordsDues
{
    public const SETTLED = 'due.settled';

    public const PAID = 'due.paid';

    public const TOPPED_UP = 'wallet.topped_up';

    private const AT_ONCE = 500;

    public function __construct(
        private readonly Installation $installation,
        private readonly DuesOfTheShop $dues,
        private readonly ShopOutbox $outbox,
    ) {
    }

    public function since(CarbonInterface $moment): void
    {
        if (!$this->installation->isOn()) {
            return;
        }
        $this->commissions(since: $moment);
        $this->earnings(since: $moment);
        $this->statements(since: $moment);
        $this->payouts(since: $moment);
        $this->topUps(since: $moment);
    }

    private function commissions(CarbonInterface $since): void
    {
        if (!Schema::hasTable(CommissionInvoice::TABLE)) {
            return;
        }
        DB::table(CommissionInvoice::TABLE)->where('allocated_at', '>=', $since)->select(['id', 'settlement_id', 'legal_entity_id'])->lazyById(self::AT_ONCE)->each(
            fn (object $paper) => $this->note(name: self::SETTLED, of: new LocalRef(type: DuesOfTheShop::COMMISSION_INVOICE, id: (string) $paper->settlement_id), legalEntityId: $paper->legal_entity_id),
        );
    }

    private function earnings(CarbonInterface $since): void
    {
        if (!Schema::hasTable('vendor_settlements')) {
            return;
        }
        DB::table('vendor_settlements')->where('updated_at', '>=', $since)->whereNotNull('approved_at')->where('seller_is', 'seller')->select(['id', 'status', 'legal_entity_id'])->lazyById(self::AT_ONCE)->each(
            fn (object $settlement) => $this->note(
                name: self::SETTLED, of: new LocalRef(type: DuesOfTheShop::SELLER_EARNING, id: (string) $settlement->id, version: $settlement->status), legalEntityId: $settlement->legal_entity_id,
            ),
        );
    }

    /** The state is the version: a statement that was agreed and then taken back is another event. */
    private function statements(CarbonInterface $since): void
    {
        if (!Schema::hasTable('profile_statements')) {
            return;
        }
        DB::table('profile_statements')->where('updated_at', '>=', $since)->whereNotNull('approved_at')->select(['id', 'status', 'legal_entity_id'])->lazyById(self::AT_ONCE)
            ->each(function (object $statement): void {
                $of = new LocalRef(type: DuesOfTheShop::CREATOR_STATEMENT, id: (string) $statement->id, version: $statement->status);
                $this->note(name: self::SETTLED, of: $of, legalEntityId: $statement->legal_entity_id);
                if ($statement->status === ProfileStatement::PAID) {
                    $this->note(name: self::PAID, of: $of, legalEntityId: $statement->legal_entity_id);
                }
            });
    }

    private function payouts(CarbonInterface $since): void
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return;
        }
        DB::table('vendor_ledger_entries')->where(['entry_type' => VendorLedgerEntry::TYPE_PAYOUT, 'status' => VendorLedgerEntry::STATUS_PAID, 'seller_is' => 'seller'])
            ->where('updated_at', '>=', $since)->select(['id', 'legal_entity_id'])->lazyById(self::AT_ONCE)
            ->each(fn (object $entry) => $this->note(name: self::PAID, of: new LocalRef(type: DuesOfTheShop::PAYOUT, id: (string) $entry->id), legalEntityId: $entry->legal_entity_id));
    }

    private function topUps(CarbonInterface $since): void
    {
        if (!Schema::hasTable('wallet_top_ups')) {
            return;
        }
        DB::table('wallet_top_ups')->join('wallet_transactions', 'wallet_transactions.id', '=', 'wallet_top_ups.wallet_transaction_id')->where('wallet_top_ups.created_at', '>=', $since)
            ->select(['wallet_top_ups.id', 'wallet_transactions.legal_entity_id', 'wallet_transactions.storefront_country'])->lazyById(self::AT_ONCE, 'wallet_top_ups.id', 'id')
            ->each(fn (object $topUp) => $this->note(
                name: self::TOPPED_UP, of: new LocalRef(type: TellsTopUps::TYPE, id: (string) $topUp->id), legalEntityId: $topUp->legal_entity_id, country: $topUp->storefront_country,
            ));
    }

    private function note(string $name, LocalRef $of, int|string|null $legalEntityId, ?string $country = null): void
    {
        $company = ((int) $legalEntityId) ?: null;
        $this->outbox->record(new ShopEvent(
            domain: $name === self::SETTLED ? OdooDomain::Commissions : OdooDomain::Payments,
            name: $name,
            of: $of,
            storefrontCountry: $country ?: $this->dues->countryOf($company),
            legalEntityId: $company,
        ));
    }
}
