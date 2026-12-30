<?php

namespace App\Services\Marketplace;

use App\Models\Admin;
use App\Models\PaymentRoutingRule;
use App\Services\Payments\WaysToPayInEachMarket;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Collection;

/**
 * Which company takes which market's money, as threads from the one to the other. That a company takes it is the answer the payment page gives
 * ({@see WaysToPayInEachMarket}); what a rule does to the thread is read off the rules that hold for that market and for what is sent inside it.
 */
final readonly class ThreadsOfPayment
{
    /** The company takes the money of the market. */
    public const RUNS = 'runs';

    /** It takes it, and is shown before the others. */
    public const FIRST = 'first';

    /** It takes it on some sums only. */
    public const DEPENDS = 'depends';

    /** A rule took the company out of the market. */
    public const CUT = 'cut';

    public function __construct(private WaysToPayInEachMarket $ways)
    {
    }

    /**
     * @param array<int, string> $gateways the codes of the companies the shop knows
     * @param Collection<int, PaymentRoutingRule> $rules
     * @return array<int, array{market: string, threads: array<string, string>}> none while the shop sells in one country: which market's money it is, is no question there
     */
    public function seenBy(?Admin $admin, array $gateways, Collection $rules): array
    {
        if (!StorefrontResolver::fromConfig()->isEnabled()) {
            return [];
        }

        $active = $rules->where('status', PaymentRoutingRule::STATUS_ACTIVE);

        return array_map(fn (array $answer): array => [
            'market' => $answer['market'],
            'threads' => array_filter(collect($gateways)->mapWithKeys(fn (string $gateway): array => [
                $gateway => $this->thread(
                    takesIt: in_array($gateway, $answer['gateways'], true),
                    rules: $active->filter(static fn (PaymentRoutingRule $rule): bool => $rule->gateway_code === $gateway
                        && $rule->storefrontMatches($answer['market'])
                        && $rule->countryMatches(StorefrontCountry::of($answer['market']))),
                ),
            ])->all()),
        ], $this->ways->seenBy(admin: $admin));
    }

    /** @param Collection<int, PaymentRoutingRule> $rules those that hold for this company in this market */
    private function thread(bool $takesIt, Collection $rules): ?string
    {
        [$onSomeSums, $always] = $rules->partition(static fn (PaymentRoutingRule $rule): bool => $rule->namesAnAmount());

        return match (true) {
            $always->contains('action', PaymentRoutingRule::ACTION_HIDE) => self::CUT,
            !$takesIt => null,
            $onSomeSums->contains('action', PaymentRoutingRule::ACTION_HIDE) => self::DEPENDS,
            $always->contains('action', PaymentRoutingRule::ACTION_PREFER) => self::FIRST,
            default => self::RUNS,
        };
    }
}
