<?php

namespace App\Services\Payments;

use App\Services\Storefront\StorefrontCurrency;

/**
 * Reads the amounts of one file as whoever wrote it meant them. A point or a comma can stand before the coins or between the thousands: a figure that has
 * both, or that is too long for a group of thousands, says which it is, and says it for the figures of the same file that do not. One nobody can tell is
 * not read at all.
 */
final class FiguresOfAStatement
{
    /** Spaces of every kind, the marks that turn the direction of a text, and the apostrophe some countries group thousands with. */
    private const NOT_PART_OF_A_FIGURE = '/[\s\x{00A0}\x{2007}\x{2009}\x{202F}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}\'\x{2019}]/u';

    private const THREE_PLACES = 3;

    /** @var array<string, true> each sign that was seen to stand before the coins */
    private array $beforeTheCoins = [];

    /** @param iterable<array{written: string, currency: string}> $lines */
    public function __construct(iterable $lines)
    {
        foreach ($lines as $line) {
            $sign = self::signBeforeTheCoins(figure: self::bare(written: $line['written'], currency: $line['currency']));
            if ($sign !== null) {
                $this->beforeTheCoins[$sign] = true;
            }
        }
    }

    /** @return string|null the figure with a point before its coins and nothing between its thousands; null where it is no number, or could be two */
    public function amountOf(string $written, string $currency): ?string
    {
        $figure = self::bare(written: $written, currency: $currency);
        if (preg_match('/^-?\d+$/', $figure) === 1) {
            return $figure;
        }

        $sign = self::signBeforeTheCoins(figure: $figure) ?? $this->signOfTheFile(figure: $figure, currency: $currency);

        return match (true) {
            self::isInThousands(figure: $figure) && $sign !== null && !str_contains($figure, $sign) => str_replace([',', '.'], '', $figure),
            $sign !== null => str_replace([$sign === '.' ? ',' : '.', $sign], ['', '.'], $figure),
            default => null,
        };
    }

    /** In the smallest coin there is nothing behind a point but noughts. */
    public function countOf(string $written, string $currency): ?string
    {
        $figure = self::bare(written: $written, currency: $currency);
        $whole = self::isInThousands(figure: $figure) ? str_replace([',', '.'], '', $figure) : preg_replace('/^(-?\d+)[.,]0{1,2}$/', '$1', $figure);

        return preg_match('/^-?\d+$/', (string) $whole) === 1 ? $whole : null;
    }

    private static function bare(string $written, string $currency): string
    {
        $figure = (string) preg_replace(self::NOT_PART_OF_A_FIGURE, '', $written);

        return $currency === '' ? $figure : (string) preg_replace('/^' . preg_quote($currency, '/') . '|' . preg_quote($currency, '/') . '$/i', '', $figure);
    }

    /** What the figure itself says about it: 1,250.00 and 12.5 and 1250.123 have a point, 1.250.000 has points that are none, and 1.250 says nothing. */
    private static function signBeforeTheCoins(string $figure): ?string
    {
        return match (true) {
            preg_match('/^-?\d{1,3}(?:,\d{2,3})*,\d{3}\.\d+$|^-?\d{1,3}(?:,\d{3}){2,}$/', $figure) === 1 => '.',
            preg_match('/^-?\d{1,3}(?:\.\d{2,3})*\.\d{3},\d+$|^-?\d{1,3}(?:\.\d{3}){2,}$/', $figure) === 1 => ',',
            preg_match('/^-?\d+([.,])(\d+)$/', $figure, $found) === 1 && !self::isInThousands(figure: $figure) => $found[1],
            default => null,
        };
    }

    private static function isInThousands(string $figure): bool
    {
        return preg_match('/^-?[1-9]\d{0,2}(?:,\d{3})+$|^-?[1-9]\d{0,2}(?:\.\d{3})+$/', $figure) === 1;
    }

    /** For 1.250 and 1,250: what the other figures of the file say, and without them a dinar has three places behind its point. */
    private function signOfTheFile(string $figure, string $currency): ?string
    {
        return match (true) {
            !self::isInThousands(figure: $figure) => null,
            count($this->beforeTheCoins) === 1 => array_key_first($this->beforeTheCoins),
            $this->beforeTheCoins === [] && str_contains($figure, '.') && app(StorefrontCurrency::class)->decimalsOf($currency) === self::THREE_PLACES => '.',
            default => null,
        };
    }
}
