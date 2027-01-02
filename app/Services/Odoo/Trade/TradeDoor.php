<?php

namespace App\Services\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradeQuestion;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\WorkAtHand;
use App\Services\Odoo\Trade\Questions\TradeQuestions;
use Closure;
use Illuminate\Support\Facades\Date;

/** What every part of the trade asks before it reads or writes a field: the day, the direction, the settings, the links and the person who decided. */
final readonly class TradeDoor
{
    /** What a policy may answer that is not a question. */
    private const DECISIONS = ['shop' => true, 'odoo' => true];

    public function __construct(public PolicyBook $policy, public LinkBook $links, public ReadsOdoo $odoo, public NamesReferences $names, public TradeQuestions $questions, public WorkAtHand $work)
    {
    }

    public function isOpen(OdooScope $scope, OdooDomain $domain): bool
    {
        $from = $this->policy->startsOn(scope: $scope, domain: $domain);

        return $from !== null && $from <= Date::now()->toDateString();
    }

    /** @param string $field a line of {@see TradeFields::MATRIX} */
    public function hears(OdooScope $scope, OdooDomain $domain, string $field): bool
    {
        return TradeFields::mayBeHeard($field)
            && $this->policy->direction(scope: $scope, domain: $domain, field: $field)->reads()
            && $this->isAskedFor(scope: $scope, domain: $domain, field: $field);
    }

    public function tells(OdooScope $scope, OdooDomain $domain, string $field): bool
    {
        return TradeFields::mayBeTold($field) && $this->policy->direction(scope: $scope, domain: $domain, field: $field)->writes();
    }

    public function isOn(OdooScope $scope, OdooDomain $domain, string $setting): bool
    {
        return in_array($this->policy->setting(scope: $scope, domain: $domain, name: $setting), [true, 1, '1'], true);
    }

    public function number(OdooScope $scope, OdooDomain $domain, string $setting): ?int
    {
        $value = $this->policy->setting(scope: $scope, domain: $domain, name: $setting);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    public function word(OdooScope $scope, OdooDomain $domain, string $setting): string
    {
        $value = $this->policy->setting(scope: $scope, domain: $domain, name: $setting);

        return is_scalar($value) && !is_bool($value) ? trim((string) $value) : '';
    }

    /**
     * Who wins a field that both sides changed: the person who saw both values, else the policy, else nobody.
     *
     * @param 'shop'|'odoo' $offers the side that offers its value
     * @return Closure(string, ?string, ?string): ?string
     */
    public function decides(OdooScope $scope, OdooDomain $domain, string $group, string $offers, ?RemoteRef $remote = null): Closure
    {
        $chosen = $remote === null ? [] : $this->questions->sidesChosen(scope: $scope, remote: $remote);

        return function (string $field, ?string $here, ?string $there) use ($scope, $domain, $group, $offers, $chosen): ?string {
            $seen = $offers === 'odoo' ? ['shop' => $here, 'odoo' => $there] : ['shop' => $there, 'odoo' => $here];
            $side = isset($chosen[$field]) && array_intersect_key($chosen[$field], $seen) == $seen
                ? $chosen[$field]['side']
                : $this->policy->decidesOn(scope: $scope, domain: $domain, field: "{$group}.{$field}");

            return isset(self::DECISIONS[$side]) ? ($side === $offers ? FieldMerge::THERE : FieldMerge::HERE) : null;
        };
    }

    /** Asks a person which value stands, in the same words from both directions. */
    public function askAboutConflicts(OdooScope $scope, OdooDomain $domain, Merged $merged, string $offers, RemoteRef $remote, LocalRef $local, string $label): void
    {
        $fields = array_map(static fn (array $values): array => $offers === 'odoo'
            ? ['shop' => $values['here'], 'odoo' => $values['there'], 'agreed' => $values['agreed']]
            : ['shop' => $values['there'], 'odoo' => $values['here'], 'agreed' => $values['agreed']], $merged->conflicts);
        ksort($fields);
        $this->questions->ask(
            scope: $scope, domain: $domain, kind: TradeQuestion::KIND_CONFLICT, reason: 'both_sides_changed_it', remote: $remote, label: $label,
            details: ['local' => ['type' => $local->type, 'id' => $local->id, 'line' => $local->line], 'fields' => $fields],
        );
    }

    /** Keeps the pair, and the values agreed on beside those agreed before. Nothing is written where nothing is new. @param array<string, string|null> $agreed */
    public function agree(OdooScope $scope, LocalRef $local, RemoteRef $remote, array $agreed): void
    {
        $last = $this->links->lastAgreed(scope: $scope, local: $local, model: $remote->model);
        $now = array_replace($last, $agreed);
        if ($now !== $last || $this->links->remoteOf(scope: $scope, local: $local, model: $remote->model) === null) {
            $this->links->tie(scope: $scope, local: $local, remote: $remote, agreed: $now);
        }
    }

    private function isAskedFor(OdooScope $scope, OdooDomain $domain, string $field): bool
    {
        return TradeFields::MATRIX[$field][0] !== TradeFields::ASKED || $this->isOn(scope: $scope, domain: $domain, setting: 'names_from_odoo');
    }
}
