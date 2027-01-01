<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooConflict;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\WeighsChanges;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\WeighedChanges;
use Illuminate\Database\Eloquent\Builder;

class ChangesOfBoth implements WeighsChanges
{
    public const OPEN = 'open';

    /** Both sides came to the same value without a decision. */
    public const SETTLED = 'settled';

    /** What a person decided: the value of this side holds. */
    public const SHOP = 'shop';

    public const ODOO = 'odoo';

    public function __construct(private readonly LinkBook $links, private readonly Policies $policies)
    {
    }

    public function weigh(OdooScope $scope, OdooDomain $domain, LocalRef $local, RemoteRef $remote, array $here, array $there): WeighedChanges
    {
        $agreed = $this->links->lastAgreed($scope, $local, $remote->model);
        [$take, $tell, $inConflict, $same] = [[], [], [], []];

        foreach (array_intersect_key($here, $there) as $field => $value) {
            if (self::isSame($value, $there[$field])) {
                $same[] = $field;
                continue;
            }
            $isKnown = array_key_exists($field, $agreed);
            $changedHere = !$isKnown || !self::isSame($value, $agreed[$field]);
            $changedThere = !$isKnown || !self::isSame($there[$field], $agreed[$field]);
            $wins = match (true) {
                $changedHere && $changedThere => $this->winner($scope, $domain, $local, $remote, $field, $value, $there[$field], $agreed[$field] ?? null),
                $changedHere => self::SHOP,
                default => self::ODOO,
            };
            $direction = $this->policies->decided($scope, $domain, $field);
            if ($wins === self::OPEN) {
                $inConflict[] = $field;
            } elseif ($wins === self::ODOO && $direction->reads()) {
                $take[$field] = $there[$field];
            } elseif ($wins === self::SHOP && $direction->writes()) {
                $tell[$field] = $value;
            }
        }
        if ($same !== []) {
            $this->of($scope, $local, $remote)->whereIn('field', $same)->where('state', self::OPEN)->update(['state' => self::SETTLED]);
        }

        return new WeighedChanges(take: $take, tell: $tell, inConflict: $inConflict);
    }

    private function winner(OdooScope $scope, OdooDomain $domain, LocalRef $local, RemoteRef $remote, string $field, mixed $here, mixed $there, mixed $agreed): string
    {
        $decides = $this->policies->decidesOn($scope, $domain, $field);
        if ($decides !== 'ask') {
            return $decides;
        }
        $values = ['here' => self::text($here), 'there' => self::text($there)];
        $conflict = $this->of($scope, $local, $remote)->where('field', $field)->first();
        // A person decided between these two values and no others.
        if ($conflict !== null && $conflict->here === $values['here'] && $conflict->there === $values['there'] && $conflict->state !== self::SETTLED) {
            return $conflict->state;
        }
        OdooConflict::query()->updateOrCreate([
            'scope_id' => $scope->id, 'local_type' => $local->type, 'local_id' => $local->id, 'local_line' => $local->line, 'model' => $remote->model, 'field' => $field,
        ], $values + ['domain' => $domain->value, 'remote_id' => $remote->id, 'agreed' => self::text($agreed), 'state' => self::OPEN, 'decided_by' => null, 'decided_at' => null]);

        return self::OPEN;
    }

    private function of(OdooScope $scope, LocalRef $local, RemoteRef $remote): Builder
    {
        return OdooConflict::query()->where('scope_id', $scope->id)->where('model', $remote->model)
            ->where('local_type', $local->type)->where('local_id', $local->id)->where('local_line', $local->line);
    }

    /** `false` is how Odoo says that a field is empty, `[7, "Name"]` how it names a record, and `12.50` is `12.5`. */
    public static function isSame(mixed $one, mixed $other): bool
    {
        return self::plain($one) === self::plain($other);
    }

    private static function plain(mixed $value): string
    {
        return match (true) {
            $value === null, $value === false, $value === '', $value === [] => '',
            $value === true => '1',
            is_array($value) && array_is_list($value) && count($value) === 2 && is_int($value[0]) && is_string($value[1]) => (string) $value[0],
            is_array($value) => json_encode($value, JSON_THROW_ON_ERROR),
            is_int($value), is_float($value), is_string($value) && preg_match('/^-?(0|[1-9]\d*)(\.\d+)?$/', $value) === 1 => self::number((string) $value),
            default => (string) $value,
        };
    }

    private static function number(string $value): string
    {
        $short = str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;

        return $short === '-0' ? '0' : $short;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
