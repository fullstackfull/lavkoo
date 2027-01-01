<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooHeard;
use App\Models\Odoo\OdooLink;
use App\Services\Odoo\Contracts\ProposesTies;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use Illuminate\Contracts\Container\Container;

/** Which record here is which record there, as a person says it: one, or all that they ticked. */
class Ties
{
    public const TAG = 'odoo.ties';

    public function __construct(
        private readonly Container $container, private readonly Links $links, private readonly Reader $reader, private readonly WaitingRoom $waiting, private readonly Trail $trail,
    ) {
    }

    /** @return array<string, ProposesTies> by `type,model` */
    public function parts(): array
    {
        $parts = [];
        foreach ($this->container->tagged(self::TAG) as $part) {
            /** @var ProposesTies $part */
            $parts[$part->type() . ',' . $part->model()] = $part;
        }

        return $parts;
    }

    /**
     * @param list<array{id: string, line: string, remote: int}> $pairs
     * @return array{tied: int, refused: array<string, string>} the refused by the id of the shop, each with a stable code
     * @throws OdooStoppedHere when Odoo did not say whether the records are there
     */
    public function tie(OdooScope $scope, ProposesTies $part, array $pairs, int $adminId): array
    {
        $ids = array_values(array_unique(array_column($pairs, 'remote')));
        $there = $ids === [] ? [] : array_map(static fn ($record): int => $record->ref->id, $this->reader->page($scope, $part->model(), [['id', 'in', $ids]], [], limit: count($ids)));
        $done = ['tied' => 0, 'refused' => []];
        foreach ($pairs as $pair) {
            $refused = match (true) {
                !$part->mayTie($scope, $pair['id'], $pair['line']) => 'not_of_this_scope',
                !in_array($pair['remote'], $there, true) => 'target_not_in_company',
                default => $this->tieOne($scope, $part, $pair, $adminId),
            };
            if ($refused === null) {
                $done['tied']++;
            } else {
                $done['refused'][$pair['id'] . ($pair['line'] === '' ? '' : ' ' . $pair['line'])] = $refused;
            }
        }

        return $done;
    }

    /** Neither record is touched, here or there. The next change finds no tie and waits for a person. */
    public function untie(int $linkId, int $adminId, string $reason): bool
    {
        $link = OdooLink::query()->find($linkId);
        if ($link === null || !$link->delete()) {
            return false;
        }
        $this->trail->write('untied', self::named($link->local_type, $link->local_id, $link->local_line), before: ['model' => $link->model, 'remote_id' => $link->remote_id, 'agreed' => $link->agreed], adminId: $adminId, scopeId: $link->scope_id, reason: $reason);

        return true;
    }

    /** @param array{id: string, line: string, remote: int} $pair */
    private function tieOne(OdooScope $scope, ProposesTies $part, array $pair, int $adminId): ?string
    {
        $local = new LocalRef(type: $part->type(), id: $pair['id'], line: $pair['line']);
        $remote = new RemoteRef(model: $part->model(), id: $pair['remote']);
        if ($this->links->remoteOf($scope, $local, $remote->model)?->id === $remote->id) {
            return null;
        }
        try {
            $this->links->tie($scope, $local, $remote);
        } catch (AlreadyTied) {
            return 'already_tied';
        }
        $this->trail->write('tied', self::named($local->type, $local->id, $local->line), after: ['model' => $remote->model, 'remote_id' => $remote->id], adminId: $adminId, scopeId: $scope->id);
        $this->waiting->readAgain(OdooHeard::query()->where(['scope_id' => $scope->id, 'model' => $remote->model, 'remote_id' => $remote->id, 'state' => OdooHeard::NEEDS_PERSON]));

        return null;
    }

    private static function named(string $type, string $id, string $line): string
    {
        return trim($type . ' ' . $id . ' ' . $line);
    }
}
