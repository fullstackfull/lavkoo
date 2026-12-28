<?php

namespace App\Services\Marketplace;

use App\Models\Scopes\SellerCountryRowScope;
use App\Models\Seller;
use App\Models\VendorPayoutRequest;
use App\Models\VendorWithdrawMethodInfo;
use App\Services\Storefront\StorefrontCountry;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Which account a shop's money of one market is sent to (K-V2): the default account of that market, else the default account that names none, else the bank
 * details on the shop's own record, which are older than both and are never read as one market's.
 */
final class PayoutDestinations
{
    private const BANK_DETAILS = ['bank_name', 'branch', 'holder_name', 'account_no'];

    /** Under this key the general account stands among the countries that have one of their own. */
    private const EVERY_MARKET = '';

    /**
     * The account's name and its details, or null when the shop has told the platform none.
     *
     * @return array<string, mixed>|null
     */
    public function of(int|string $sellerId, ?string $country): ?array
    {
        $accounts = $this->defaultsOf(sellerId: $sellerId);

        return $accounts[$country ?? self::EVERY_MARKET] ?? $accounts[self::EVERY_MARKET] ?? $this->ofTheShopsRecord(sellerId: $sellerId);
    }

    /**
     * The account a payout is sent to, as the person who pays it reads it: what each field of it says, by the name of the field. A payout of before accounts
     * could name a market says nothing of an account here, as it never did.
     *
     * @return array<string, string>
     */
    public function asWrittenOn(VendorPayoutRequest $payout): array
    {
        if (!AccountsPerMarket::areToldApartIn(AccountsPerMarket::PAYOUTS)) {
            return [];
        }

        return collect((array) $payout->method_details)
            ->filter(static fn (mixed $value): bool => is_scalar($value) && (string) $value !== '')
            ->mapWithKeys(static fn (mixed $value, string|int $field): array => [Str::of((string) $field)->replace('_', ' ')->ucfirst()->toString() => (string) $value])
            ->all();
    }

    /**
     * The same account for a list, where it is enough to tell one from another: the end of each figure, and the rest of it hidden.
     *
     * @param array<string, string> $account
     * @return array<string, string>
     */
    public static function hidden(array $account): array
    {
        return array_map(static fn (string $value): string => '••••' . (mb_strlen($value) > 8 ? mb_substr($value, -4) : ''), $account);
    }

    /** What a field of an account is called to the person who pays it. A field the platform does not know keeps the name the shop's method gave it. */
    public static function nameOf(string $field): string
    {
        return match (Str::lower($field)) {
            'method name' => translate('method_name'),
            'iban' => translate('iban'),
            'name', 'holder name' => translate('holder_name'),
            'bank name' => translate('bank_name'),
            'branch' => translate('branch'),
            'account no', 'account number' => translate('account_number'),
            default => $field,
        };
    }

    /**
     * Make a change to the shop's accounts, and open the days of waiting of each market whose money would go somewhere else for it. A market's own account
     * holds up that market alone; the account that names none holds up every market, one with an account of its own as well. A shop that names its first
     * account sends no money anywhere new.
     *
     * @template TAnswer
     * @param Closure(): TAnswer $change
     * @return TAnswer
     */
    public function change(int|string $sellerId, Closure $change, int|string|null $changedBy = null, ?string $ip = null): mixed
    {
        if (!AccountsPerMarket::areToldApartIn(AccountsPerMarket::ACCOUNTS)) {
            return $change();
        }

        return DB::transaction(function () use ($sellerId, $change, $changedBy, $ip): mixed {
            Seller::query()->whereKey($sellerId)->lockForUpdate()->first();
            $before = $this->ofEachMarket(sellerId: $sellerId);
            $answer = $change();
            $after = $this->ofEachMarket(sellerId: $sellerId);

            foreach ($this->marketsSentElsewhere(before: $before, after: $after) as $market) {
                app(PayoutService::class)->recordBankChange(
                    sellerId: $sellerId,
                    previous: $before[$market],
                    current: $after[$market],
                    changedBy: $changedBy,
                    changedByType: 'seller',
                    ip: $ip,
                    country: $market === self::EVERY_MARKET ? null : $market,
                );
            }

            return $answer;
        });
    }

    /**
     * The general account's change is every market's, so a market that only follows it is not told apart from it.
     *
     * @param array<string, array<string, mixed>|null> $before
     * @param array<string, array<string, mixed>|null> $after
     * @return list<string>
     */
    private function marketsSentElsewhere(array $before, array $after): array
    {
        $moved = array_filter(array_keys($after), static fn (string $market): bool => $before[$market] !== null && $before[$market] !== $after[$market]);

        return array_values(in_array(self::EVERY_MARKET, $moved, true)
            ? array_filter($moved, static fn (string $market): bool => $market === self::EVERY_MARKET || $before[$market] !== $before[self::EVERY_MARKET])
            : $moved);
    }

    /** @return array<string, array<string, mixed>|null> */
    private function ofEachMarket(int|string $sellerId): array
    {
        $accounts = $this->defaultsOf(sellerId: $sellerId);
        $general = $accounts[self::EVERY_MARKET] ?? $this->ofTheShopsRecord(sellerId: $sellerId);
        $each = [self::EVERY_MARKET => $general];

        foreach (StorefrontCountry::served() as $country) {
            $each[$country] = $accounts[$country] ?? $general;
        }

        return $each;
    }

    /**
     * The account in use of each market that has one, by its country.
     *
     * @return array<string, array<string, mixed>>
     */
    private function defaultsOf(int|string $sellerId): array
    {
        return VendorWithdrawMethodInfo::query()
            ->withoutGlobalScope(SellerCountryRowScope::class)
            ->where(['user_id' => $sellerId, 'is_active' => 1, 'is_default' => 1])
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(static fn (VendorWithdrawMethodInfo $account): array => [
                (string) $account->getAttribute(AccountsPerMarket::COLUMN) => ['method_name' => $account->method_name] + (array) $account->method_info,
            ])
            ->all();
    }

    /** @return array<string, string>|null */
    private function ofTheShopsRecord(int|string $sellerId): ?array
    {
        $details = array_filter(Seller::query()->whereKey($sellerId)->first(self::BANK_DETAILS)?->only(self::BANK_DETAILS) ?? []);

        return $details === [] ? null : $details;
    }
}
