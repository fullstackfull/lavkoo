<?php

namespace App\Services\Payments\Panel\Data;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use Brick\Math\BigDecimal;

/**
 * What the settings of paying say, whole: which accounts are on, which market each of them serves, and what a market offers in which order.
 *
 * Every row has a key made of what it is about, so two people who add the same thing meet in one row and two versions are compared row by row. Only the
 * fields named here exist: what is not known is dropped when it is read, so a key of a provider cannot get into a draft, a version or a difference.
 *
 *  accounts     "12"               on
 *  assignments  "12|AE|3|AED"      account, market, company, currency; channels, methods, countries, products, closed, min, max, from, until, priority, on
 *  offers       "ziina|AE|*|*"     gateway, market, currency, channel ("*" for every one); on, position, is_default, name_ar, name_en, environment
 *
 * An assignment with no channel or no way serves none; one that names no country, product or closed category leaves that to the contract. In an offer a field that is null says nothing, and a wider row answers.
 * An offer hides or says nothing: no row can show what another one hides, so "shown" is never written.
 */
final readonly class SettingsContent
{
    public const ACCOUNTS = 'accounts';
    public const ASSIGNMENTS = 'assignments';
    public const OFFERS = 'offers';
    public const SECTIONS = [self::ACCOUNTS, self::ASSIGNMENTS, self::OFFERS];

    public const EVERY = '*';

    /**
     * @param array<string, array{on: bool}> $accounts
     * @param array<string, array<string, mixed>> $assignments
     * @param array<string, array<string, mixed>> $offers
     */
    private function __construct(public array $accounts, public array $assignments, public array $offers)
    {
    }

    /** @param array<string, mixed> $content */
    public static function fromArray(array $content): self
    {
        return new self(
            accounts: self::rows($content[self::ACCOUNTS] ?? [], static fn (string $key, array $row): ?array => ctype_digit($key) ? ['on' => (bool) ($row['on'] ?? false)] : null),
            assignments: self::rows($content[self::ASSIGNMENTS] ?? [], self::assignment(...)),
            offers: self::rows($content[self::OFFERS] ?? [], self::offer(...)),
        );
    }

    /** @return array{accounts: array<string, mixed>, assignments: array<string, mixed>, offers: array<string, mixed>} */
    public function toArray(): array
    {
        return [self::ACCOUNTS => $this->accounts, self::ASSIGNMENTS => $this->assignments, self::OFFERS => $this->offers];
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }

    /** @param array<string, mixed>|null $row null takes the row away */
    public function with(string $section, string $key, ?array $row): self
    {
        $content = $this->toArray();

        if ($row === null) {
            unset($content[$section][$key]);
        } else {
            $content[$section][$key] = $row + ($content[$section][$key] ?? []);
        }

        return self::fromArray($content);
    }

    public static function assignmentKey(int $account, string $market, int $company, string $currency): string
    {
        return implode('|', [$account, strtoupper($market), $company, strtoupper($currency)]);
    }

    public static function offerKey(string $gateway, ?string $market = null, ?string $currency = null, ?string $channel = null): string
    {
        return implode('|', [$gateway, strtoupper($market ?? self::EVERY), strtoupper($currency ?? self::EVERY), $channel ?? self::EVERY]);
    }

    /** @return array<string, mixed> what this row says, or nothing at all where there is none */
    public function offerOf(string $gateway, ?string $market = null, ?string $currency = null, ?string $channel = null): array
    {
        return $this->offers[self::offerKey(gateway: $gateway, market: $market, currency: $currency, channel: $channel)] ?? [];
    }

    /** @return array<string, array<string, mixed>> */
    public function assignmentsOf(int $account): array
    {
        return array_filter($this->assignments, static fn (array $row): bool => $row['account'] === $account);
    }

    /** @return list<string> the markets an account serves, those it is stopped in left out unless they are asked for */
    public function marketsOf(int $account, bool $alsoStopped = false): array
    {
        return array_values(array_unique(array_column(
            array_filter($this->assignmentsOf(account: $account), static fn (array $row): bool => $alsoStopped || $row['on']),
            'market',
        )));
    }

    /** @return array<string, array<string, mixed>> */
    private static function rows(mixed $rows, callable $read): array
    {
        $kept = [];
        foreach (is_array($rows) ? $rows : [] as $key => $row) {
            $clean = is_array($row) ? $read((string) $key, $row) : null;
            if ($clean !== null) {
                $kept[(string) $key] = $clean;
            }
        }
        ksort($kept, SORT_STRING);

        return $kept;
    }

    /** @return array<string, mixed>|null */
    private static function assignment(string $key, array $row): ?array
    {
        if (preg_match('/^(\d+)\|([A-Z0-9_-]{2,16})\|(\d+)\|([A-Z]{3})$/', $key, $said) !== 1) {
            return null;
        }

        return [
            'account' => (int) $said[1],
            'market' => $said[2],
            'company' => (int) $said[3],
            'currency' => $said[4],
            'on' => (bool) ($row['on'] ?? false),
            'priority' => max(1, (int) ($row['priority'] ?? 10)),
            'channels' => self::among(PaymentChannel::cases(), $row['channels'] ?? []),
            'methods' => self::among(PaymentMethodKind::cases(), $row['methods'] ?? []),
            'countries' => self::list(array_map(strtoupper(...), array_filter((array) ($row['countries'] ?? []), is_string(...))), '/^[A-Z]{2}$/'),
            'products' => self::list((array) ($row['products'] ?? []), '/^[\w.:-]{1,64}$/'),
            'closed' => array_map(intval(...), self::list((array) ($row['closed'] ?? []), '/^[1-9]\d{0,18}$/')),
            'min' => self::amount($row['min'] ?? null),
            'max' => self::amount($row['max'] ?? null),
            'from' => self::text($row['from'] ?? null),
            'until' => self::text($row['until'] ?? null),
        ];
    }

    /** @return array<string, mixed>|null null also for a row that says nothing */
    private static function offer(string $key, array $row): ?array
    {
        if (preg_match('/^([a-z0-9_-]{2,60})\|(\*|[A-Z0-9_-]{2,16})\|(\*|[A-Z]{3})\|(\*|[a-z_]+)$/', $key, $said) !== 1) {
            return null;
        }

        $says = [
            'on' => isset($row['on']) && !$row['on'] ? false : null,
            'position' => isset($row['position']) && (int) $row['position'] > 0 ? (int) $row['position'] : null,
            'is_default' => isset($row['is_default']) ? (bool) $row['is_default'] : null,
            'name_ar' => self::text($row['name_ar'] ?? null),
            'name_en' => self::text($row['name_en'] ?? null),
            'environment' => in_array($row['environment'] ?? null, ['live', 'test'], true) ? $row['environment'] : null,
        ];

        return array_filter($says, static fn (mixed $value): bool => $value !== null) === []
            ? null
            : ['gateway' => $said[1], 'market' => $said[2], 'currency' => $said[3], 'channel' => $said[4]] + $says;
    }

    /** @param list<\BackedEnum> $cases @return list<string> in the order of the enum, so the same choice is the same row */
    private static function among(array $cases, mixed $chosen): array
    {
        return array_values(array_intersect(array_column($cases, 'value'), array_filter((array) $chosen, 'is_string')));
    }

    /** @param array<mixed> $chosen @return list<string> what is written as it has to be, in one order, so the same choice is the same row */
    private static function list(array $chosen, string $as): array
    {
        $kept = array_values(array_unique(array_filter(array_map(static fn (mixed $one): string => is_scalar($one) ? trim((string) $one) : '', $chosen), static fn (string $one): bool => preg_match($as, $one) === 1)));
        sort($kept, SORT_NATURAL);

        return $kept;
    }

    /** 10, 10.0 and 10.00 are one limit; what is not a figure is no limit and is refused by the form before it comes here. */
    private static function amount(mixed $amount): ?string
    {
        return is_scalar($amount) && preg_match('/^\d{1,15}(\.\d{1,6})?$/', trim((string) $amount)) === 1
            ? (string) BigDecimal::of(trim((string) $amount))->strippedOfTrailingZeros()
            : null;
    }

    private static function text(mixed $text): ?string
    {
        $text = is_scalar($text) ? trim((string) $text) : '';

        return $text === '' ? null : mb_substr($text, 0, 120);
    }
}
