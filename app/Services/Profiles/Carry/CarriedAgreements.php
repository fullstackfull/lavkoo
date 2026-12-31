<?php

namespace App\Services\Profiles\Carry;

use App\Http\Requests\Admin\Profiles\CommissionRuleRequest;
use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\ProfileType;
use App\Services\Profiles\Commission\CommissionRules;
use App\Services\Profiles\ProfileRefusedException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * What people earn, carried only by whoever ticks it, and only what holds for everybody or for a type: a person, a product or a list is of one shop alone. Here it is asked
 * for like any other agreement and waits for a second person. Whether the shop works anything out, and whether it pays, is never in a file.
 */
class CarriedAgreements
{
    private const SAID = ['scope', 'kind', 'percent', 'fixed_amount', 'currency', 'min_amount', 'max_amount', 'base', 'steps', 'storefront_country', 'ends_at'];
    private const MOST = 50;

    public function __construct(private readonly CommissionRules $rules)
    {
    }

    /** @return list<array<string, mixed>> */
    public function inForce(): array
    {
        $types = ProfileType::query()->pluck('key', 'id');

        return $this->rules->inForceAt(now())->whereIn('scope', ['shop', 'type'])
            ->map(static fn (ProfileCommissionRule $rule): array => array_filter($rule->only(self::SAID)) + ($rule->scope === 'type' ? ['type' => $types[$rule->scope_id] ?? ''] : []))
            ->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public function readable(array $said): array
    {
        return array_values(array_filter(array_slice(array_map(static fn (mixed $one): array => is_array($one) ? array_intersect_key($one, array_flip([...self::SAID, 'type'])) : [], $said), 0, self::MOST)));
    }

    /**
     * What this shop would ask for, each with the reason where it cannot.
     *
     * @param list<array<string, mixed>> $said
     * @return Collection<int, array{values: array<string, mixed>, rule: ProfileCommissionRule|null, type: ProfileType|null, instead_of: ProfileCommissionRule|null, why_not: string|null}>
     */
    public function here(array $said): Collection
    {
        $inForce = $this->rules->inForceAt(now());

        return collect($said)->map(function (array $one) use ($inForce): array {
            $type = ($one['scope'] ?? '') === 'type' ? ProfileType::query()->where('key', (string) ($one['type'] ?? ''))->first() : null;
            try {
                $values = $this->checked($one, $type);
            } catch (ValidationException $refused) {
                return ['values' => [], 'rule' => null, 'type' => $type, 'instead_of' => null, 'why_not' => (string) collect($refused->errors())->flatten()->first()];
            }
            $rule = new ProfileCommissionRule($values);
            $holds = $inForce->first(static fn (ProfileCommissionRule $other): bool => [$other->scope, $other->scope_id, $other->storefront_country] === [$rule->scope, (int) $rule->scope_id, $rule->storefront_country]);

            return ['values' => $values, 'rule' => $rule, 'type' => $type, 'instead_of' => $holds, 'why_not' => $holds !== null && self::sameAs($holds, $rule) ? translate('it_is_in_force_here_already') : null];
        });
    }

    /** Asks a second person for each. What already waits for one is not asked for twice. */
    public function ask(array $said, int $by): int
    {
        return $this->here($said)->filter(static fn (array $one): bool => $one['why_not'] === null)->filter(function (array $one) use ($by): bool {
            try {
                $this->rules->propose(values: $one['values'], by: $by, insteadOf: $one['instead_of']);
            } catch (ProfileRefusedException) {
                return false;
            }

            return true;
        })->count();
    }

    /** The door of the form decides here too, so that a file asks for nothing a person could not. */
    private function checked(array $one, ?ProfileType $type): array
    {
        $request = CommissionRuleRequest::create(uri: '/', method: 'POST', parameters: ['scope' => in_array($one['scope'] ?? '', ['shop', 'type'], true) ? $one['scope'] : '', 'type_id' => $type?->id] + array_filter($one));
        $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

        return $request->asAnAgreement();
    }

    private static function sameAs(ProfileCommissionRule $one, ProfileCommissionRule $other): bool
    {
        $said = static fn (ProfileCommissionRule $rule): array => [$rule->kind, $rule->percent, $rule->fixed_amount, $rule->currency, $rule->min_amount, $rule->max_amount, $rule->base, $rule->steps, $rule->ends_at?->toDateTimeString()];

        return $said($one) == $said($other);
    }
}
