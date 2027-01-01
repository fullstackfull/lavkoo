<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\LendingProgramme;

/** Which company that lends is carried by which gateway, and what that gateway says of it. */
final class ProgrammeRegister
{
    /** @var list<ProgrammeAt>|null */
    private ?array $rows = null;

    public function __construct(private readonly ProgrammesOfEgypt $egypt)
    {
    }

    /** @return list<ProgrammeAt> */
    public function all(): array
    {
        return $this->rows ??= iterator_to_array($this->egypt->all(), false);
    }

    public function at(string $programme, string $gateway): ?ProgrammeAt
    {
        foreach ($this->all() as $row) {
            if ($row->programme->value === $programme && $row->gateway === $gateway) {
                return $row;
            }
        }

        return null;
    }

    /** @return list<ProgrammeAt> */
    public function carriersOf(LendingProgramme $programme): array
    {
        return array_values(array_filter($this->all(), static fn (ProgrammeAt $row): bool => $row->programme === $programme));
    }
}
