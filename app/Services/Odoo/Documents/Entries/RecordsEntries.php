<?php

namespace App\Services\Odoo\Documents\Entries;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Installation;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Finds the amounts that moved between accounts lately. Each row is an event once; the same row found again is the same event. */
class RecordsEntries
{
    public const MOVED = 'entry.moved';

    private const AT_ONCE = 500;

    public function __construct(
        private readonly Installation $installation,
        private readonly EntriesOfTheShop $entries,
        private readonly ShopOutbox $outbox,
    ) {
    }

    public function since(CarbonInterface $moment): void
    {
        if (!$this->installation->isOn()) {
            return;
        }
        foreach (EntriesOfTheShop::IN_THE_BOOK_OF_RIDERS as $type => $word) {
            $this->note(type: $type, table: 'delivery_man_transactions', where: static fn (Builder $rows) => $rows->where('transaction_type', $word)->where('created_at', '>=', $moment));
        }
        $this->note(type: EntriesOfTheShop::RIDER_PAYOUT, table: 'withdraw_requests', where: static fn (Builder $rows) => $rows->whereNotNull('delivery_man_id')->where('updated_at', '>=', $moment));
        foreach (EntriesOfTheShop::IN_THE_BOOK_OF_POINTS as $type => $word) {
            $this->note(type: $type, table: 'loyalty_point_transactions', where: static fn (Builder $rows) => $rows->where('transaction_type', $word)->where('created_at', '>=', $moment));
        }
        $this->note(type: EntriesOfTheShop::POINTS_TURNED, table: 'wallet_transactions', where: static fn (Builder $rows) => $rows->where('transaction_type', 'loyalty_point')->where('created_at', '>=', $moment));
        $this->note(type: EntriesOfTheShop::GIFT, table: 'wallet_transactions', where: static fn (Builder $rows) => $rows->where('created_at', '>=', $moment)->where(
            static fn (Builder $gift) => $gift->where('admin_bonus', '>', 0)
                ->when(Schema::hasTable('referral_reward_grants'), static fn (Builder $one) => $one->orWhereIn('id', DB::table('referral_reward_grants')->whereNotNull('wallet_transaction_id')->select('wallet_transaction_id'))),
        ));
    }

    private function note(string $type, string $table, callable $where): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        DB::table($table)->tap($where)->select('id')->lazyById(self::AT_ONCE)->each(function (object $row) use ($type): void {
            $entry = $this->entries->of(of: $of = new LocalRef(type: $type, id: (string) $row->id));
            if ($entry !== null) {
                $this->outbox->record(new ShopEvent(domain: OdooDomain::Payments, name: self::MOVED, of: $of, storefrontCountry: $entry->country, legalEntityId: $entry->legalEntityId));
            }
        });
    }
}
