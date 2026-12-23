<?php

namespace Tests\Support;

/**
 * A page prints no amount in the money of another market.
 *
 * The token a form carries is forty random letters and digits, and one page in a hundred carries one that spells KD. It is read out first, so what is
 * found is money and not chance.
 */
trait FindsNoMoneyOfAnotherMarket
{
    private function assertPrintsNoMoneyIn(string $symbol, string $page, string $message = ''): void
    {
        $this->assertStringNotContainsString($symbol, (string) preg_replace('/\b[A-Za-z0-9]{40}\b/', '', $page), $message);
    }
}
