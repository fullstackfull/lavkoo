<?php

namespace Tests\Feature\Odoo\Matching;

use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\Contracts\MayBeSwitchedOff;
use App\Services\Odoo\Matching\Contracts\SaysHowFarItRead;
use App\Services\Odoo\Matching\Contracts\TakesCorrections;
use App\Services\Odoo\Matching\Data\Correction;
use App\Services\Odoo\Matching\Data\SideRead;
use Illuminate\Container\Container;
use RuntimeException;

/** A part as a test wants it: its rows, how far they were read, and what it does with a correction. */
final class FakeMatchingRows implements GivesRowsToMatch, MayBeSwitchedOff, SaysHowFarItRead, TakesCorrections
{
    /** @var array<int, list<MatchingRow>> by scope */
    public array $rows = [];
    /** @var list<SideRead> */
    public array $reads = [];
    /** After so many rows the other side hangs up. */
    public ?int $breaksAfter = null;
    /** @var list<Correction> */
    public array $corrections = [];
    public int $asked = 0;
    public bool $isOn = true;

    /** @param list<string> $needs */
    public function __construct(private readonly string $kind, public array $needs)
    {
    }

    /** The real parts give their rows to the same tag. What a test of the centre compares is what the test itself says, and nothing else. */
    public static function alone(Container $app, self $source): void
    {
        (static function () use ($app): void {
            $app->tags['odoo.matching'] = [];
        })->bindTo(null, Container::class)();
        $app->instance(self::class, $source);
        $app->tag([self::class], 'odoo.matching');
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function isOnFor(OdooScope $scope): bool
    {
        return $this->isOn;
    }

    public function needsSides(): array
    {
        return $this->needs;
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        $this->asked++;
        foreach ($this->rows[$scope->id] ?? [] as $place => $row) {
            if ($place === $this->breaksAfter) {
                throw new RuntimeException('the other side hung up');
            }
            yield $row;
        }
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        return array_filter($this->rows[$scope->id] ?? [], static fn (MatchingRow $row): bool => $row->event === "{$local->type}:{$local->id}");
    }

    public function read(OdooScope $scope, MatchingPeriod $period): array
    {
        return $this->reads;
    }

    public function take(OdooScope $scope, Correction $correction): ?string
    {
        $this->corrections[] = $correction;

        return 'reversal-' . $correction->number;
    }
}
