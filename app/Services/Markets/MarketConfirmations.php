<?php

namespace App\Services\Markets;

use App\Models\ShippingMethod;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontDecisionRecord;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Services\Storefront\StorefrontResolver;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Container\Attributes\Singleton;
use InvalidArgumentException;

/**
 * What somebody outside the platform confirmed for a market that was added from the panel: that cash is collected there, that a transfer is received there,
 * that one of its shipping methods is really carried out there. The platform has these for the markets it already sells in; for a new one it assumes
 * nothing, so each stays closed until a person writes down who confirmed it, when, and where that is kept.
 *
 * A gateway is not among them: what a provider confirmed is recorded with the company's own account ({@see \App\Services\Payments\GatewayAgreements}).
 *
 * Cash and transfers are a matter of the country, for every shop in it. A shipping method belongs to one shop, and its confirmation names it: when that
 * method is switched off or removed, what was confirmed is gone with it.
 */
#[Singleton]
final class MarketConfirmations
{
    public const SHIPPING = 'shipping';

    public const WAYS_TO_PAY = [StorefrontPaymentMethods::CASH_ON_DELIVERY, StorefrontPaymentMethods::OFFLINE_PAYMENT];

    public const KINDS = [...self::WAYS_TO_PAY, self::SHIPPING];

    private const SETTING_OF = 'storefront_confirmed_';

    private const TEXTS = ['confirmed_by', 'reference', 'confirmed_on', 'recorded_by'];

    public function __construct(private readonly StorefrontDecisionRecord $decisions)
    {
    }

    public static function settingName(string $kind, string $storefront): string
    {
        return self::SETTING_OF . $kind . '_' . strtolower(self::keptUnder(kind: $kind, storefront: $storefront));
    }

    public function stands(string $kind, string $storefront): bool
    {
        return $this->of(kind: $kind, storefront: $storefront) !== null;
    }

    /**
     * What is on record, or null when nothing complete is, or when the shipping method it speaks of is not offered any more.
     *
     * @return array{confirmed_by: string, reference: string, confirmed_on: string, recorded_by: string, shipping_method_id?: int}|null
     */
    public function of(string $kind, string $storefront): ?array
    {
        $record = $this->decisions->of(setting: self::settingName(kind: $kind, storefront: $storefront));

        if (!is_array($record) || count(array_filter(array_intersect_key($record, array_flip(self::TEXTS)))) !== count(self::TEXTS)) {
            return null;
        }

        return $kind !== self::SHIPPING || $this->isOffered(methodId: (int) ($record['shipping_method_id'] ?? 0), storefront: $storefront) ? $record : null;
    }

    /**
     * @param string $confirmedBy the provider, the courier or the person with the authority who confirmed it
     * @param string $confirmedOn the day they did, as 2027-01-31
     * @param string $by the person who writes it down
     * @throws InvalidArgumentException with the reason, when it cannot be recorded
     */
    public function record(string $kind, string $storefront, string $confirmedBy, string $reference, string $confirmedOn, string $by, ?int $shippingMethodId = null): void
    {
        $refusal = $this->refusalToTouch(kind: $kind, storefront: $storefront)
            ?? $this->refusalOf(confirmedBy: trim($confirmedBy), reference: trim($reference), confirmedOn: trim($confirmedOn))
            ?? ($kind === self::SHIPPING && !$this->isOffered(methodId: (int) $shippingMethodId, storefront: $storefront)
                ? 'Choose a shipping method that belongs to this market and is switched on.'
                : null);

        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }

        $this->decisions->write(
            setting: self::settingName(kind: $kind, storefront: $storefront),
            record: [
                'confirmed_by' => trim($confirmedBy),
                'reference' => trim($reference),
                'confirmed_on' => trim($confirmedOn),
                'recorded_by' => trim($by),
                'recorded_at' => CarbonImmutable::now()->toIso8601String(),
                ...$kind === self::SHIPPING ? ['shipping_method_id' => $shippingMethodId] : [],
            ],
            action: "storefront.{$kind}.confirmed",
            country: self::keptUnder(kind: $kind, storefront: $storefront),
        );
    }

    /** Takes a confirmation away, which closes what it opened. False when there was none. */
    public function withdraw(string $kind, string $storefront, string $by): bool
    {
        $refusal = $this->refusalToTouch(kind: $kind, storefront: $storefront);

        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }

        return $this->decisions->withdraw(
            setting: self::settingName(kind: $kind, storefront: $storefront),
            action: "storefront.{$kind}.confirmation_withdrawn",
            country: self::keptUnder(kind: $kind, storefront: $storefront),
            context: ['withdrawn_by' => trim($by)],
        );
    }

    private static function keptUnder(string $kind, string $storefront): string
    {
        return $kind === self::SHIPPING ? strtoupper(trim($storefront)) : StorefrontCountry::of($storefront);
    }

    /** Read without the scopes of the employee who asks: whether a market is ready is not a matter of who is looking. */
    private function isOffered(int $methodId, string $storefront): bool
    {
        return ShippingMethod::query()->withoutGlobalScopes()
            ->whereKey($methodId)
            ->where(StorefrontMarketRows::COLUMN, strtoupper(trim($storefront)))
            ->where('status', 1)
            ->exists();
    }

    private function refusalToTouch(string $kind, string $storefront): ?string
    {
        $code = strtoupper(trim($storefront));

        return match (true) {
            !in_array($kind, self::KINDS, true) => "[{$kind}] is not something that is confirmed here.",
            !in_array($code, StorefrontResolver::fromConfig()->configuredCountries(), true) => "{$code} is not a market of this platform.",
            !MarketRegister::added(self::keptUnder(kind: $kind, storefront: $code)) => "{$code} was not added from the panel: what it offers is decided where it always was.",
            default => null,
        };
    }

    private function refusalOf(string $confirmedBy, string $reference, string $confirmedOn): ?string
    {
        $limit = StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH;
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $confirmedOn);

        return match (true) {
            $confirmedBy === '' || mb_strlen($confirmedBy) > $limit => "Say who confirmed it, in at most {$limit} characters.",
            StorefrontDecisionRecord::namesATool($confirmedBy) => 'A confirmation names a company or a person, not a tool or an assistant.',
            $reference === '' || mb_strlen($reference) > $limit => "Say where it is written down: the contract, the letter or the ticket, in at most {$limit} characters.",
            $day === false || $day->format('Y-m-d') !== $confirmedOn => 'Give the day it was confirmed, as 2027-01-31.',
            $day > now() => 'A confirmation cannot be of a day that has not come.',
            default => null,
        };
    }
}
