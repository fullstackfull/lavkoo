<?php

namespace App\Console\Commands\Concerns;

use App\Exceptions\SellerMarketGrantRefusedException;
use App\Services\Marketplace\SellerMarketDecision;
use App\Services\Marketplace\SellerMarketGrants;
use App\Services\Marketplace\SellerMarketScope;

/** What the two commands that change the markets of a seller read from the operator, and what both print of the answer. */
trait ReadsASellerMarketRequest
{
    /** @throws SellerMarketGrantRefusedException when it is left out where it is needed, or is not a positive whole number */
    private function positive(mixed $given, string $what): int
    {
        $given = trim((string) $given);

        return ctype_digit($given) && (int) $given > 0
            ? (int) $given
            : throw new SellerMarketGrantRefusedException("{$what} must be a positive whole number.");
    }

    private function staffId(): int
    {
        return $this->option('staff') === null ? SellerMarketScope::OWNER_STAFF_ID : $this->positive(given: $this->option('staff'), what: '--staff');
    }

    /**
     * Who decided and why, or null while the operator only asks to be told: nothing is written without --write.
     *
     * @throws SellerMarketGrantRefusedException when it is to be written and one of the two is missing
     */
    private function decision(string $by): ?SellerMarketDecision
    {
        if (!$this->option('write')) {
            return null;
        }

        $reason = trim((string) $this->option('reason'));

        if ($reason === '') {
            throw new SellerMarketGrantRefusedException('Say why: --reason is kept on the audit trail beside the change.');
        }

        return new SellerMarketDecision(adminId: $this->positive(given: $this->option($by), what: "--{$by}, the id of the admin who decided,"), reason: $reason);
    }

    /** @param array{before: array<string, int|null>, after: array<string, int|null>} $outcome */
    private function report(array $outcome, int $sellerId, int $staffId, SellerMarketGrants $grants, SellerMarketScope $scope): void
    {
        $who = $staffId === SellerMarketScope::OWNER_STAFF_ID ? "Seller {$sellerId}" : "Staff member {$staffId} of seller {$sellerId}";
        $this->line("{$who}, stored until now: " . $this->inWords(markets: $outcome['before'], staffId: $staffId) . '.');

        if ($outcome['before'] === $outcome['after']) {
            $this->info('Nothing to change.');
        } elseif ($this->option('write')) {
            $this->info('Stored now: ' . $this->inWords(markets: $outcome['after'], staffId: $staffId) . '.');
        } else {
            $this->line('Would be stored: ' . $this->inWords(markets: $outcome['after'], staffId: $staffId) . '.');
            $this->warn('Nothing was written. Add --write to make the change.');
        }

        if ($staffId !== SellerMarketScope::OWNER_STAFF_ID) {
            $this->line("Seller {$sellerId} itself: " . $this->inWords(markets: $grants->stored(sellerId: $sellerId), staffId: SellerMarketScope::OWNER_STAFF_ID) . '. Nobody who works there reaches further.');
        }

        $scope->enabled()
            ? $this->info('Markets are enforced.')
            : $this->warn('GCC_SELLER_MARKET_SCOPES is off: what is stored waits, and is not enforced yet.');
    }

    /** @param array<string, int|null> $markets */
    private function inWords(array $markets, int $staffId): string
    {
        if ($markets === []) {
            return $staffId === SellerMarketScope::OWNER_STAFF_ID ? 'no market, so nothing narrows the shop' : 'no market, so they work wherever the shop does';
        }

        return implode(', ', array_map(
            static fn (string $market, ?int $roleId): string => $market . ($roleId === null ? '' : " with role {$roleId}"),
            array_keys($markets),
            $markets,
        ));
    }
}
