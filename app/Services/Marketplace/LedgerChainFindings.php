<?php

namespace App\Services\Marketplace;

use App\Models\VendorLedgerEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * The entries of the sellers' ledger that would stand in the wrong chain on the day chains are told apart. Read by `gcc:ledger:chains`; it changes nothing.
 */
final class LedgerChainFindings
{
    private const REFUND_OF_A_LINE = 'refund_order_details';

    private const LINE = 'order_details';

    public function __construct(private readonly VendorLedger $ledger)
    {
    }

    /**
     * Refunds whose entry names another currency, or another company, than the earning of the same line: apart, the earning is payable and the refund is
     * a debt nobody collects.
     *
     * @return list<array{entry: int, seller: int, line: string, says: string, earning_says: string}>
     */
    public function returnsApartFromTheirEarning(): array
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return [];
        }

        $found = [];

        foreach (VendorLedgerEntry::query()->where('reference_type', self::REFUND_OF_A_LINE)->orderBy('id')->lazyById() as $return) {
            $earning = VendorLedgerEntry::query()
                ->forSeller($return->seller_id, $return->seller_is)
                ->where(['entry_type' => VendorLedgerEntry::TYPE_ORDER_EARNING, 'reference_type' => self::LINE, 'reference_id' => $return->reference_id])
                ->first();

            if ($earning !== null && $this->labelsOf($earning) !== $this->labelsOf($return)) {
                $found[] = [
                    'entry' => $return->id, 'seller' => $return->seller_id, 'line' => (string) $return->reference_id,
                    'says' => $this->labelsOf($return), 'earning_says' => $this->labelsOf($earning),
                ];
            }
        }

        return $found;
    }

    /**
     * Money in another currency than the platform's own that names no company: nothing says which company owes it.
     *
     * @return list<array{seller: int, currency: string, entries: int, amount: float}>
     */
    public function entriesOfNoCompany(): array
    {
        if (!$this->ledger->recordsCompanies()) {
            return [];
        }

        return VendorLedgerEntry::query()
            ->whereNull(LedgerChain::ENTITY_COLUMN)
            ->whereNotNull('currency')
            ->where(fn (Builder $entry): Builder => $entry->whereRaw("TRIM(currency) <> ''")
                ->whereRaw('UPPER(TRIM(currency)) <> ?', [$this->ledger->currencyCode(label: $this->ledger->baseCurrency())]))
            ->groupBy('seller_id', 'currency')
            ->orderBy('seller_id')
            ->selectRaw('seller_id, currency, COUNT(*) as entries, SUM(credit) - SUM(debit) as amount')
            ->get()
            ->map(static fn (VendorLedgerEntry $row): array => [
                'seller' => $row->seller_id, 'currency' => $row->currency, 'entries' => (int) $row->entries, 'amount' => round((float) $row->amount, 4),
            ])
            ->all();
    }

    /**
     * Sellers no payout can be drawn for while the chains are told apart, because their books name a currency they never sold in.
     *
     * @return list<array{seller: int, currencies: string}>
     */
    public function sellersNamedInError(): array
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return [];
        }

        $found = [];

        foreach (VendorLedgerEntry::query()->select('seller_id', 'seller_is')->distinct()->orderBy('seller_id')->get() as $seller) {
            $currencies = $this->ledger->currenciesNamedInError(sellerId: $seller->seller_id, sellerIs: $seller->seller_is);

            if ($currencies !== []) {
                $found[] = ['seller' => $seller->seller_id, 'currencies' => implode(', ', $currencies)];
            }
        }

        return $found;
    }

    private function labelsOf(VendorLedgerEntry $entry): string
    {
        return $this->ledger->chainOf($entry)->key();
    }
}
