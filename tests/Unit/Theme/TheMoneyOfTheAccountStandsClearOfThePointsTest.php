<?php

declare(strict_types=1);

namespace Tests\Unit\Theme;

use Tests\TestCase;

/** In the card of the account the money of the wallet and the points stand beside each other. A shop that counts in thousands writes more than half a line of money, and it lay over the points. */
class TheMoneyOfTheAccountStandsClearOfThePointsTest extends TestCase
{
    public function test_the_two_share_a_line_only_while_both_fit_on_it(): void
    {
        $sheet = (string) file_get_contents(public_path('assets/lavkoo/css/areas/account.css'));

        self::assertStringContainsString('flex-wrap:wrap', $this->ruleOf(name: 'body.lk .lk-self__holds', sheet: $sheet));
        self::assertStringContainsString('min-width:max-content', $this->ruleOf(name: 'body.lk .lk-self__holds>a', sheet: $sheet));
    }

    private function ruleOf(string $name, string $sheet): string
    {
        preg_match('~(?:^|})' . preg_quote($name, '~') . '\{([^}]*)}~', $sheet, $rule);

        return $rule[1] ?? "no rule of {$name}";
    }
}
