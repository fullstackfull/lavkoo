<?php

namespace App\Services\Approvals;

use App\Exceptions\StaffCountryScopeRefusedException;
use App\Models\Admin;
use Carbon\CarbonInterface;

/**
 * Whether a change to the countries of an employee waits for a second person (G-14).
 *
 * The change is made by a command on the server, where nobody is signed in, so the person who asked is the admin the command names: the one
 * admin who can never approve it. The answer is given in the panel, and the same command is then run again.
 *
 * Giving a country asks, and so does taking back every country, which leaves the employee with no restriction at all. Taking back some of
 * them only narrows what somebody may see and never waits. A country may name a role that takes away from the employee's own: exchanging one
 * for another, or emptying it, may give something back and asks, while naming the first one never waits.
 */
final class StaffCountryApproval
{
    public const GIVING = 'gcc:staff-country:assign';

    public const LIFTING = 'gcc:staff-country:revoke --all';

    public const CHANGING_THE_ROLE = 'gcc:staff-country:role';

    /** The module that manages the employees of the panel. */
    private const MODULE = 'people';

    public function __construct(private readonly SecondApprover $approver)
    {
    }

    /**
     * Asked immediately before the rows are written. Several countries belong to no single market, so nobody restricted to one may agree to them.
     *
     * @param list<string> $countries what the change adds, what it takes back, or whose role it changes
     * @param string|null $role the role the employee works with there afterwards, in words, when the change names one
     *
     * @throws StaffCountryScopeRefusedException while the change waits
     */
    public function required(
        string $operation,
        object $employee,
        array $countries,
        ?int $askedBy,
        ?string $reason,
        ?CarbonInterface $until = null,
        ?string $role = null,
    ): void {
        if (!$this->approver->isOn(action: GuardedAction::StaffCountries)) {
            return;
        }

        $asker = Admin::query()->find($askedBy);

        if ($asker === null) {
            throw new StaffCountryScopeRefusedException('A second person has to approve this, so name the admin who asked for it.');
        }

        $sought = ['country' => implode(', ', $countries), 'until' => $until?->format('Y-m-d H:i')] + ($role === null ? [] : ['role' => $role]);
        $waits = $this->approver->whyItWaits(
            change: new GuardedChange(
                action: GuardedAction::StaffCountries,
                operation: $operation,
                content: ['employee' => (int) $employee->id] + $sought,
                facts: ['about' => (string) $employee->name, 'shown' => array_filter($sought)],
                permissions: [self::MODULE],
                country: count($countries) === 1 && $operation !== self::LIFTING ? $countries[0] : null,
                subject: ['type' => Admin::class, 'id' => (int) $employee->id],
            ),
            asker: $asker,
            reason: $reason,
        );

        if ($waits !== null) {
            throw new StaffCountryScopeRefusedException($waits);
        }
    }
}
