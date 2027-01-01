<?php

namespace App\Services\Odoo\Engine;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooAnswer;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use Closure;

class Reader implements ReadsOdoo
{
    private const PAGE = 200;

    public function __construct(private readonly Line $line, private readonly Shapes $shapes, private readonly Gate $gate)
    {
    }

    public function all(OdooScope $scope, string $model, array $where, array $fields): iterable
    {
        $promised = $this->count($scope, $model, $where);
        $read = 0;
        $last = 0;
        do {
            $page = $this->page($scope, $model, [...$where, ['id', '>', $last]], $fields, limit: self::PAGE);
            foreach ($page as $record) {
                $read++;
                $last = $record->ref->id;
                yield $record;
            }
        } while (count($page) === self::PAGE);

        // A server that cuts its pages short looks like the end of the list. Records that were deleted meanwhile are told from it by counting again.
        if ($read < $promised && $read < $this->count($scope, $model, $where)) {
            throw new OdooStoppedHere('odoo_read_was_incomplete', $model);
        }
    }

    public function one(OdooScope $scope, RemoteRef $ref, array $fields): ?RemoteRecord
    {
        // An archived record is there all the same, and Odoo leaves it out of a search that does not say so.
        return $this->page($scope, $ref->model, [['id', '=', $ref->id]], $fields, limit: 1, withArchived: true)[0] ?? null;
    }

    public function count(OdooScope $scope, string $model, array $where): int
    {
        $domain = $this->narrowed($scope, $model, $where);
        $answer = $this->ask($scope, static fn (OdooClient $client, SalesChannelAccount $account) => $client->countOf($account, $model, $domain, self::contextOf($scope)));

        return is_int($answer->value) ? $answer->value : throw new OdooStoppedHere('odoo_answer_could_not_be_read', $model);
    }

    public function has(OdooScope $scope, string $model, array $fields = []): bool
    {
        $this->assertOpen($scope);
        $shape = $this->shapes->of($scope->accountId, $model);

        return $shape !== null && array_diff($fields, array_keys($shape), ['id']) === [];
    }

    /**
     * The fields that are kept in the database and not worked out when they are asked for.
     *
     * @param list<string> $leavingOut kinds of field
     * @return list<string>
     */
    public function keptFieldsOf(OdooScope $scope, string $model, array $leavingOut): array
    {
        $this->assertOpen($scope);
        $shape = $this->shapes->of($scope->accountId, $model) ?? [];

        return array_keys(array_filter($shape, static fn (array $field): bool => ($field['store'] ?? false) === true && !in_array($field['type'] ?? '', $leavingOut, true)));
    }

    /**
     * One page, in the order asked for, of the company of the scope and of what belongs to no company.
     *
     * @param list<array{0: string, 1: string, 2: mixed}|string> $where
     * @param list<string> $fields
     * @return list<RemoteRecord>
     */
    public function page(OdooScope $scope, string $model, array $where, array $fields, int $limit, int $offset = 0, string $order = 'id asc', bool $withArchived = false): array
    {
        $domain = $this->narrowed($scope, $model, $where);
        $shape = $this->shapes->of($scope->accountId, $model) ?? [];
        $missing = array_diff($fields, array_keys($shape), ['id']);
        if ($missing !== []) {
            throw new OdooStoppedHere('odoo_has_no_such_field', $model . '.' . implode(',', $missing));
        }
        $asked = array_values(array_unique(['id', ...$fields, ...array_intersect(['write_date', 'company_id'], array_keys($shape))]));
        $context = self::contextOf($scope) + ($withArchived ? ['active_test' => false] : []);
        $answer = $this->ask($scope, static fn (OdooClient $client, SalesChannelAccount $account) => $client->page($account, $model, $domain, $asked, $limit, $offset, $order, $context));
        if (!is_array($answer->value) || !array_is_list($answer->value)) {
            throw new OdooStoppedHere('odoo_answer_could_not_be_read', $model);
        }

        return array_map(fn (mixed $record): RemoteRecord => $this->record($scope, $model, $record, $shape), $answer->value);
    }

    /** @param array<string, array<string, mixed>> $shape */
    private function record(OdooScope $scope, string $model, mixed $record, array $shape): RemoteRecord
    {
        if (!is_array($record) || !is_int($record['id'] ?? null)) {
            throw new OdooStoppedHere('odoo_answer_could_not_be_read', $model);
        }
        $company = is_array($record['company_id'] ?? null) ? ($record['company_id'][0] ?? null) : ($record['company_id'] ?? null);
        if (is_int($company) && $company !== $scope->companyId && $model !== 'res.company') {
            throw new OdooStoppedHere('odoo_answered_for_another_company', $model);
        }
        $writtenAt = $record['write_date'] ?? null;

        return new RemoteRecord(new RemoteRef($model, $record['id']), WireValues::fromOdoo($record, $shape), is_string($writtenAt) ? $writtenAt : null);
    }

    /** @param list<mixed> $where */
    private function narrowed(OdooScope $scope, string $model, array $where): array
    {
        $this->assertOpen($scope);
        $shape = $this->shapes->of($scope->accountId, $model) ?? throw new OdooStoppedHere('odoo_has_no_such_model', $model);
        $company = match (true) {
            $model === 'res.company' => [['id', '=', $scope->companyId]],
            ($shape['company_id']['type'] ?? null) === 'many2one' => [['company_id', 'in', [$scope->companyId, false]]],
            // Since 18 an account is shared by companies it names in a list.
            ($shape['company_ids']['type'] ?? null) === 'many2many' => ['|', ['company_ids', 'in', [$scope->companyId]], ['company_ids', '=', false]],
            default => [],
        };

        return [...$company, ...$where];
    }

    private function assertOpen(OdooScope $scope): void
    {
        $why = $this->gate->holds($scope, Gate::READING);
        if ($why !== null) {
            throw new OdooStoppedHere($why);
        }
    }

    private function ask(OdooScope $scope, Closure $call): OdooAnswer
    {
        $answer = $this->line->call($scope->accountId, $call);

        return $answer->ok() ? $answer : throw new OdooStoppedHere(Line::reasonOf($answer));
    }

    /** One company and no other, so that a value kept per company, a cost among them, is that company's. */
    public static function contextOf(OdooScope $scope): array
    {
        return ['allowed_company_ids' => [$scope->companyId]];
    }
}
