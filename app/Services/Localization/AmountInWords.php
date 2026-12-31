<?php

namespace App\Services\Localization;

use Closure;
use Illuminate\Container\Attributes\Singleton;

/**
 * An amount of money as those who read a language write it: "1 234,50 €" in French and "1.234,50 €" in Italian, the sign after the figure and never apart from it.
 * Every other language of the shop writes "€1,234.50", with the sign on the side chosen in the panel.
 *
 * It is about writing alone: which figure stands there and how many decimals it has is decided before. A file that is opened in a spreadsheet is read by a program
 * whatever language its reader speaks, and is written inside {@see asAFileKeepsThem()}.
 */
#[Singleton]
final class AmountInWords
{
    /** "€", "1,234", ".50" and what stands after them. */
    private const PARTS = '/^(\D*)([\d,٬٠-٩]+)([.٫][\d٠-٩]+)?(\D*)$/u';

    /** The same of a language that parts its thousands with a point or a space, and writes a comma before its decimals. */
    private const PARTS_WITH_A_COMMA = '/^(\D*)(\d{1,3}(?:[.\x{A0}\x{202F}]\d{3})+|\d+)(,\d+)?(\D*)$/u';

    private bool $isForAFile = false;

    /** The figure alone: "1,234.50", "1 234,50", "1.234,50". */
    public function figure(string|int|float|null $amount, int $decimals): string
    {
        return $this->asItsReadersWrite(number_format($amount ?? 0, $decimals));
    }

    /** A figure that is written the English way already. */
    public function asItsReadersWrite(string $written): string
    {
        return $this->isForAFile ? $written : NumberInWords::inTheMarksOf(written: $written, language: $this->language());
    }

    /** A figure and the sign or the code of its currency. The side and the gap are those of a language that has no habit of its own. */
    public function besideItsSign(string $figure, string $sign, bool $isSignFirst, string $gap): string
    {
        return match (true) {
            $sign === '' => $figure,
            $this->standsBeforeItsSign() => $figure . "\u{00A0}" . $sign,
            default => $isSignFirst ? $sign . $gap . $figure : $figure . $gap . $sign,
        };
    }

    /** A part of a hundred: "12.5%", "12,5 %" in French, "12,5%" in Italian. */
    public function percent(string|int|float|null $figure): string
    {
        $gap = !$this->isForAFile && NumberInWords::partsThePercentSign(language: $this->language()) ? "\u{00A0}" : '';

        return $this->asItsReadersWrite(written: (string) $figure) . $gap . '%';
    }

    /**
     * A written amount in four parts: what stands before it, its whole, its fraction with the mark before it, and what stands after it.
     *
     * @return array{string, string, string, string}
     */
    public function partsOf(string $written): array
    {
        $isRead = $this->standsBeforeItsSign() && preg_match(self::PARTS_WITH_A_COMMA, $written, $parts) === 1 || preg_match(self::PARTS, $written, $parts) === 1;

        return $isRead ? array_slice($parts, 1) + ['', '', '', ''] : ['', $written, '', ''];
    }

    /** Runs the callback with every amount written as a program reads it, whoever asked for the file. */
    public function asAFileKeepsThem(Closure $callback): mixed
    {
        $before = $this->isForAFile;
        $this->isForAFile = true;

        try {
            return $callback();
        } finally {
            $this->isForAFile = $before;
        }
    }

    private function standsBeforeItsSign(): bool
    {
        return !$this->isForAFile && NumberInWords::hasMarksOfItsOwn(language: $this->language());
    }

    private function language(): string
    {
        return preg_split('/[-_]/', getDefaultLanguage())[0];
    }
}
