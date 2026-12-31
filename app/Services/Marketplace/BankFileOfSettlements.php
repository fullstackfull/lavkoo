<?php

namespace App\Services\Marketplace;

use App\Models\LegalEntity;
use App\Models\VendorSettlement;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Platform\Policy;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;

/**
 * The approved settlements as a file for the bank: one transfer for each, in one currency. It is a list and moves nothing: a settlement is still marked
 * paid by a person, once the bank has sent it.
 *
 * A shop without an account, one whose account was changed a short while ago and one whose papers do not allow a payout are left out, and the page says so.
 */
final class BankFileOfSettlements
{
    public const RULE = 'settlements_as_a_bank_file';

    private const HOLDER = ['holder name', 'account holder', 'account holder name', 'account name', 'name'];

    private const ACCOUNT = ['iban', 'account no', 'account number'];

    public function __construct(
        private readonly Policy $policy,
        private readonly PayoutDestinations $destinations,
        private readonly PayoutService $payouts,
        private readonly SellerVerificationService $verification,
        private readonly StorefrontCurrency $currencies,
        private readonly VendorLedger $ledger,
    ) {
    }

    public function isOn(): bool
    {
        return (bool) $this->policy->get(self::RULE);
    }

    /** @return array<string, array{lines: int, sum: Money, left_out: int}> by currency */
    public function ready(): array
    {
        return $this->isOn() ? $this->transfers()->groupBy('currency')->map(static fn (Collection $transfers): array => [
            'lines' => $transfers->whereNull('left_out')->count(),
            'sum' => Money::sum($transfers->whereNull('left_out')->pluck('amount')),
            'left_out' => $transfers->whereNotNull('left_out')->count(),
        ])->sortKeys()->all() : [];
    }

    /** @return list<list<string>> */
    public function linesOf(string $currency): array
    {
        return $this->transfers()
            ->where('currency', $currency)
            ->whereNull('left_out')
            ->map(fn (array $transfer): array => [
                $transfer['reference'],
                $transfer['holder'],
                $transfer['account'],
                $transfer['bank'],
                $transfer['branch'],
                $transfer['amount']->toScale($this->currencies->decimalsKeptIn($currency)),
                $currency,
            ])
            ->values()
            ->all();
    }

    /** @return Collection<int, array{reference: string, currency: string, amount: Money, holder: string, account: string, bank: string, branch: string, left_out: string|null}> */
    private function transfers(): Collection
    {
        return VendorSettlement::query()
            ->where('status', VendorSettlement::STATUS_APPROVED)
            ->where('net_amount', '>', 0)
            ->orderBy('id')
            ->get()
            ->toBase()
            ->map(function (VendorSettlement $settlement): array {
                $country = $this->countryOf($settlement);
                $account = $this->accountOf(sellerId: $settlement->seller_id, country: $country);

                return $account + [
                    'reference' => $settlement->reference,
                    'currency' => $this->ledger->currencyCode($settlement->currency) ?: $this->ledger->currencyCode($this->ledger->baseCurrency()),
                    'amount' => Money::of($settlement->getRawOriginal('net_amount')),
                    'left_out' => match (true) {
                        $account['account'] === '' => 'no_account',
                        $this->payouts->isInCoolingPeriod(sellerId: $settlement->seller_id, country: $country) => 'changed_lately',
                        !$this->verification->isPayoutEligible(sellerId: $settlement->seller_id, country: $country) => 'papers',
                        default => null,
                    },
                ];
            });
    }

    private function countryOf(VendorSettlement $settlement): ?string
    {
        return AccountsPerMarket::isOn() && $settlement->legal_entity_id !== null
            ? LegalEntity::query()->whereKey($settlement->legal_entity_id)->value('country')
            : null;
    }

    /** @return array{holder: string, account: string, bank: string, branch: string} */
    private function accountOf(int $sellerId, ?string $country): array
    {
        $told = collect($this->destinations->of(sellerId: $sellerId, country: $country))
            ->filter(static fn (mixed $value): bool => is_scalar($value) && trim((string) $value) !== '')
            ->mapWithKeys(static fn (mixed $value, string $field): array => [mb_strtolower(trim(str_replace('_', ' ', $field))) => trim((string) $value)]);
        $first = static fn (array $names): string => (string) $told->only($names)->sortBy(static fn (string $value, string $name): int => array_search($name, $names, true))->first();

        return ['holder' => $first(self::HOLDER), 'account' => $first(self::ACCOUNT), 'bank' => $first(['bank name', 'bank']), 'branch' => $first(['branch', 'branch name'])];
    }
}
