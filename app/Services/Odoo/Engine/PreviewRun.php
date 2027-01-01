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
     * @return array{is_whole: bool, read: int, results: array<string, int>, examples: array<string, list<string>>, not_there: list<string>} examples as `model,id`; the models
     *     that this release of Odoo has not, of which therefore nothing was looked at
     * @throws OdooStoppedHere
     */
    public function run(OdooScope $scope, OdooDomain $domain, int $seconds = 50): array
    {
        $until = now()->addSeconds($seconds);
        $found = ['is_whole' => true, 'read' => 0, 'results' => [], 'examples' => [], 'not_there' => []];
        foreach ($this->container->tagged(HearingRun::HEARERS) as $hearer) {
            /** @var HearsOdoo $hearer */
            if ($hearer->domain() !== $domain) {
                continue;
            }
            if (!$this->reader->has($scope, $hearer->model())) {
                $found['not_there'] = array_values(array_unique([...$found['not_there'], $hearer->model()]));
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
        OdooPolicy::query()->where('scope_id', $scope->id)->where('domain', $domain->value)->get()->each(static fn (OdooPolicy $policy): bool => $policy->update([
            'preview' => $found + ['version' => $policy->version, 'at' => now()->toIso8601String()],
        ]));

        return $found;
    }

    /** A person saw what it would do and lets the domain begin. False when there is no preview of what is decided now. */
    public function accept(OdooScope $scope, OdooDomain $domain, int $adminId): bool
    {
        $policy = OdooPolicy::query()->where('scope_id', $scope->id)->where('domain', $domain->value)->first();
        if ($policy === null || ($policy->preview['version'] ?? null) !== $policy->version
            || OdooPolicy::query()->whereKey($policy->id)->where('version', $policy->version)->update(['previewed_at' => now(), 'previewed_by' => $adminId]) !== 1) {
            return false;
        }
        $this->trail->write('preview_accepted', $domain->value, after: $policy->preview['results'], adminId: $adminId, scopeId: $scope->id);

        return true;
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
