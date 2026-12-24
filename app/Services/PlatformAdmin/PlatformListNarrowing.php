<?php

namespace App\Services\PlatformAdmin;

use App\Enums\PlatformAdmin\AlertCondition;
use App\Exceptions\PlatformAdminApiException;
use App\Models\PlatformAdminGrant;
use Illuminate\Http\Request;

/**
 * What one market's list was asked to hold less than everything of: only what an alert counted (`condition`), only one row (`id`), or both.
 *
 * It narrows and never widens. The market is asked for and checked first, so an id of another market, and one that is not under the condition any
 * more, is an empty page and says nothing about whether such a row exists.
 *
 * A condition counted from the health of a market asks for `health` beside the list's own capability: its rows are what an alert withheld from a grant
 * without `health` is about.
 */
final readonly class PlatformListNarrowing
{
    public function __construct(public ?AlertCondition $condition = null, public ?int $id = null)
    {
    }

    /**
     * @param string $list the list that was asked for, by the name it has in the API
     *
     * @throws PlatformAdminApiException for a condition this list is not counted by, for one whose alert the grant is not shown, and for an id that is not one
     */
    public static function fromRequest(Request $request, string $list): self
    {
        return new self(
            condition: $request->query('condition') === null ? null : self::conditionAskedFor(request: $request, list: $list),
            id: $request->query('id') === null ? null : PlatformAdminBody::id(request: $request, field: 'id'),
        );
    }

    /** @return array{condition: ?string, id: ?int} what the answer says it was narrowed to, null where it was not */
    public function toArray(): array
    {
        return ['condition' => $this->condition?->value, 'id' => $this->id];
    }

    /** @throws PlatformAdminApiException */
    private static function conditionAskedFor(Request $request, string $list): AlertCondition
    {
        $conditions = array_column(AlertCondition::ofList(list: $list), 'value');
        $condition = AlertCondition::from(PlatformAdminBody::oneOf(request: $request, field: 'condition', allowed: $conditions));

        $mayReadTheHealth = PlatformAdminPrincipal::fromRequest(request: $request)->can(PlatformAdminGrant::CAPABILITY_HEALTH);

        if (!$mayReadTheHealth && PlatformAlertService::isCountedFromTheHealth(list: $list, condition: $condition)) {
            throw PlatformAdminApiException::capabilityNotAllowed(capability: PlatformAdminGrant::CAPABILITY_HEALTH);
        }

        return $condition;
    }
}
