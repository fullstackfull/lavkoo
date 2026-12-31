<?php

namespace App\Services\Marketplace;

use App\Models\CommissionInvoice;
use App\Models\LegalEntity;
use App\Models\Seller;
use App\Models\Shop;
use App\Models\VendorLedgerEntry;
use App\Models\VendorSettlement;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Platform\Policy;
use App\Services\Storefront\CompanyNumberSeries;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The invoice of the platform to a shop for the commission of one settlement, numbered in the series of the company that sold the goods.
 *
 * It is written once the settlement is approved, because its figures are frozen then, and it says what the ledger already took: the commission charged,
 * less what went back to the shop with returned goods. It charges nothing. Where the platform names a tax, that tax is shown as contained in the commission,
 * so that the total of the paper is the amount the shop was charged. More given back than charged makes the paper a credit note of the same series.
 *
 * The switch ships off. Whether a country asks for such an invoice, and with which tax, is an accountant's to say.
 */
final class CommissionInvoices
{
    public const RULE = 'commission_is_invoiced';

    public const TAX = 'commission_invoice_tax_percent';

    /** Beside the orders of the company its invoices of commission are told apart by the letter C. */
    private const FORMAT = '{series}-C{number:6}';

    public function __construct(
        private readonly Policy $policy,
        private readonly CompanyNumberSeries $series,
        private readonly LegalEntityRegistry $companies,
        private readonly StorefrontCurrency $currencies,
        private readonly VendorLedger $ledger,
    ) {
    }

    public function isOn(): bool
    {
        return (bool) $this->policy->get(self::RULE) && Schema::hasTable(CommissionInvoice::TABLE);
    }

    public function of(VendorSettlement $settlement): ?CommissionInvoice
    {
        return $this->isOn() ? CommissionInvoice::query()->where('settlement_id', $settlement->id)->first() : null;
    }

    /** @return Collection<int, CommissionInvoice> the papers of one shop, the newest first */
    public function ofShop(int $sellerId): Collection
    {
        return $this->isOn()
            ? CommissionInvoice::query()->where(['seller_id' => $sellerId, 'seller_is' => 'seller'])->latest('id')->get()
            : collect();
    }

    /** The settlement is approved already, so an invoice that cannot be written now is reported and holds nothing up. */
    public function afterApproval(VendorSettlement $settlement): void
    {
        try {
            if ($this->isOn() && $this->whyNone($settlement) === null) {
                $this->issue($settlement);
            }
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    /** Why this settlement has no invoice and can get none now, as a key of the words, or null when one can be written. */
    public function whyNone(VendorSettlement $settlement): ?string
    {
        return match (true) {
            !$settlement->isLocked() => 'the_commission_is_invoiced_once_the_settlement_is_approved',
            count($this->currenciesOf($settlement)) > 1 => 'this_settlement_holds_more_than_one_currency_and_cannot_be_invoiced_as_one',
            $this->figuresOf($settlement)['total']->isZero() => 'no_commission_is_left_to_invoice_in_this_settlement',
            $this->companyOf($settlement) === null => 'write_down_your_company_and_the_name_of_its_invoice_series_first',
            default => null,
        };
    }

    /** The invoice of this settlement, written now when it has none. A settlement is invoiced once, whatever changes later. */
    public function issue(VendorSettlement $settlement): ?CommissionInvoice
    {
        $given = $this->of($settlement);

        if ($given !== null || !$this->isOn() || $this->whyNone($settlement) !== null) {
            return $given;
        }

        $company = $this->companyOf($settlement);
        $figures = $this->figuresOf($settlement);

        $this->series->take(
            table: CommissionInvoice::TABLE,
            paper: ['settlement_id' => $settlement->id],
            series: trim((string) $company->invoice_series_key),
            format: self::FORMAT,
            order: ['storefront_country' => $company->country, 'legal_entity_id' => $company->id],
            dated: now(),
            andWrite: [
                'settlement_reference' => $settlement->reference,
                'seller_id' => $settlement->seller_id,
                'seller_is' => $settlement->seller_is,
                'currency' => $this->currenciesOf($settlement)[0],
                'charged' => (string) $figures['charged'],
                'given_back' => (string) $figures['given_back'],
                'net_amount' => (string) $figures['net'],
                'tax_percent' => (string) $figures['percent'],
                'tax_amount' => (string) $figures['tax'],
                'total_amount' => (string) $figures['total'],
                'issuer' => json_encode($this->companies->identityOf($company), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'recipient' => json_encode($this->shopOf($settlement), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'period_start' => $settlement->period_start,
                'period_end' => $settlement->period_end,
            ],
        );

        return $this->of($settlement);
    }

    /** @return array{charged: Money, given_back: Money, total: Money, percent: Money, tax: Money, net: Money} */
    private function figuresOf(VendorSettlement $settlement): array
    {
        $commission = $this->commissionOf($settlement);
        $decimals = $this->currencies->decimalsKeptIn($this->currenciesOf($settlement)[0] ?? null);
        $charged = Money::sum($commission->map(static fn (VendorLedgerEntry $entry): Money => Money::of($entry->debit)))->round($decimals);
        $givenBack = Money::sum($commission->map(static fn (VendorLedgerEntry $entry): Money => Money::of($entry->credit)))->round($decimals);
        $total = $charged->minus($givenBack);
        $percent = Money::of($this->policy->float(self::TAX));
        $tax = $total->times($percent)->dividedBy($percent->plus(100))->round($decimals);

        return ['charged' => $charged, 'given_back' => $givenBack, 'total' => $total, 'percent' => $percent, 'tax' => $tax, 'net' => $total->minus($tax)];
    }

    /** @return Collection<int, VendorLedgerEntry> */
    private function commissionOf(VendorSettlement $settlement): Collection
    {
        return $settlement->entries()->where('entry_type', VendorLedgerEntry::TYPE_COMMISSION_CHARGE)->get(['id', 'debit', 'credit', 'currency'])->toBase();
    }

    /** @return list<string> */
    private function currenciesOf(VendorSettlement $settlement): array
    {
        return $this->commissionOf($settlement)
            ->map(fn (VendorLedgerEntry $entry): string => $this->ledger->currencyCode($entry->currency) ?: $this->ledger->currencyCode($this->ledger->baseCurrency()))
            ->unique()
            ->values()
            ->all();
    }

    /** The company the settlement names, or the only one there is. Of several, none is guessed. */
    private function companyOf(VendorSettlement $settlement): ?LegalEntity
    {
        if (!$this->companies->isEnabled()) {
            return null;
        }

        $company = $settlement->legal_entity_id === null
            ? LegalEntity::query()->where('status', true)->limit(2)->get()
            : collect([$this->companies->byId($settlement->legal_entity_id)])->filter();

        return $company->count() === 1 && trim((string) $company->first()->invoice_series_key) !== '' ? $company->first() : null;
    }

    /** @return array{name: string, address: string, tax_number: string} */
    private function shopOf(VendorSettlement $settlement): array
    {
        $shop = Shop::query()->withoutGlobalScopes()->where('seller_id', $settlement->seller_id)->first();
        $person = Seller::query()->withoutGlobalScopes()->whereKey($settlement->seller_id)->first();

        return [
            'name' => trim((string) $shop?->name) ?: trim($person?->f_name . ' ' . $person?->l_name),
            'address' => trim((string) $shop?->address),
            'tax_number' => trim((string) $shop?->tax_identification_number),
        ];
    }
}
