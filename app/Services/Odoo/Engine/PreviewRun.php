<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooPolicy;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/** Says what a first import would make, change, refuse and leave to a person. Whatever a part writes on the way is taken back. */
class PreviewRun
{
    private const EXAMPLES = 10;

    public function __construct(private readonly Container $container, private readonly Reader $reader, private readonly Trail $trail)
    {
    }

    /**
     * @return array{is_whole: bool, read: int, results: array<string, int>, examples: array<string, list<string>>} examples as `model,id`
     * @throws OdooStoppedHere
     */
    public function run(OdooScope $scope, OdooDomain $domain, int $seconds = 50): array
    {
        $until = now()->addSeconds($seconds);
        $found = ['is_whole' => true, 'read' => 0, 'results' => [], 'examples' => []];
        foreach ($this->container->tagged(HearingRun::HEARERS) as $hearer) {
            /** @var HearsOdoo $hearer */
            if ($hearer->domain() !== $domain) {
                continue;
            }
            foreach ($this->reader->all($scope, $hearer->model(), $hearer->where($scope), $hearer->fields($scope)) as $record) {
                if (now()->gte($until)) {
                    $found['is_whole'] = false;
                    break 2;
                }
                $result = $this->resultOf(static fn (): string => $hearer->preview($scope, $record)->value);
                $found['read']++;
                $found['results'][$result] = ($found['results'][$result] ?? 0) + 1;
                if (count($found['examples'][$result] ?? []) < self::EXAMPLES) {
                    $found['examples'][$result][] = $record->ref->model . ',' . $record->ref->id;
                }
            }
        }

        return $found;
    }

    /** A person saw what it would do and lets the domain begin. */
    public function accept(OdooScope $scope, OdooDomain $domain, int $adminId): void
    {
        OdooPolicy::query()->where('scope_id', $scope->id)->where('domain', $domain->value)->update(['previewed_at' => now(), 'previewed_by' => $adminId]);
        $this->trail->write('preview_accepted', $domain->value, adminId: $adminId, scopeId: $scope->id);
    }

    /** @param callable(): string $preview */
    private function resultOf(callable $preview): string
    {
        DB::beginTransaction();
        try {
            return $preview();
        } finally {
            DB::rollBack();
        }
    }
}
