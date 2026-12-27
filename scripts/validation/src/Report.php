<?php

namespace Lavkoo\Validation;

/** Every figure of the dashboard, counted from the inventory and from what the runs wrote. It holds no figure of its own. */
final class Report
{
    /** @var array<string, array{status: string, opened: bool, mocked: bool, markets: array<string, string>}> */
    public readonly array $states;

    /** @var list<string> features a result names and the inventory does not hold */
    public readonly array $unknown;

    /**
     * @param array<string, array<string, mixed>> $features by id
     * @param list<array<string, mixed>> $results oldest first
     * @param array<string, array<string, mixed>> $defects by id
     * @param array<string, int> $reached
     */
    public function __construct(public readonly array $features, public readonly array $results, public readonly array $defects, public readonly array $reached)
    {
        $latest = [];
        $unknown = [];
        foreach ($results as $result) {
            foreach ($result['features'] as $id) {
                if (!isset($features[$id])) {
                    $unknown[$id] = true;
                    continue;
                }
                $latest[$id][implode('|', [implode(',', $result['market']), $result['scenario'], $result['role'] ?? '', $result['browser'] ?? '', $result['device'] ?? ''])] = $result;
            }
        }
        $this->unknown = array_keys($unknown);
        $states = [];
        foreach ($features as $id => $feature) {
            $states[$id] = $this->stateOf($feature, $latest[$id] ?? []);
        }
        $this->states = $states;
    }

    /**
     * @param callable(array<string, mixed>): bool|null $where which features are counted
     * @return array<string, int> all, testable, tested, each of the six statuses; and beside them how many of those not tested merely opened, how many of those blocked answered through a mock, and how many a run went through
     */
    public function totals(?callable $where = null): array
    {
        $totals = ['all' => 0, 'testable' => 0, 'tested' => 0] + array_fill_keys(Results::STATUSES, 0) + ['opened' => 0, 'mocked' => 0, 'reached' => 0];
        foreach ($this->features as $id => $feature) {
            if ($where !== null && !$where($feature)) {
                continue;
            }
            $state = $this->states[$id];
            $totals['all']++;
            $totals[$state['status']]++;
            $totals['testable'] += (int) !in_array($state['status'], [Results::BLOCKED, Results::NOT_AUTHORIZED, Results::NOT_APPLICABLE], true);
            $totals['tested'] += (int) in_array($state['status'], [Results::PASSED, Results::FAILED], true);
            $totals['opened'] += (int) ($state['opened'] && $state['status'] === Results::NOT_TESTED);
            $totals['mocked'] += (int) ($state['mocked'] && $state['status'] === Results::BLOCKED);
            $totals['reached'] += (int) isset($this->reached[$id]);
        }

        return $totals;
    }

    /** @return array<string, array<string, int>> value of the fact => its totals */
    public function by(string $fact): array
    {
        $values = array_unique(array_map(static fn (array $feature): string => (string) ($feature[$fact] ?? ''), $this->features));
        $totals = [];
        foreach ($values as $value) {
            $totals[$value] = $this->totals(static fn (array $feature): bool => (string) ($feature[$fact] ?? '') === $value);
        }

        return $totals;
    }

    /** @return array<string, array<string, int>> market => of the features that exist in it: all, and how each stands there */
    public function markets(): array
    {
        $markets = [];
        foreach (Results::MARKETS as $market) {
            $counts = ['all' => 0, 'opened' => 0] + array_fill_keys(Results::STATUSES, 0);
            foreach ($this->features as $id => $feature) {
                if ($feature['market'] !== Feature::EACH_MARKET && !in_array($market, explode(',', $feature['market']), true)) {
                    continue;
                }
                $counts['all']++;
                $state = $this->states[$id]['markets'][$market] ?? null;
                $counts['opened'] += (int) ($state === 'opened');
                $counts[$state === null || $state === 'opened' ? $this->standing($id) : $state]++;
            }
            $markets[$market] = $counts;
        }

        return $markets;
    }

    /** @return array<string, array{results: int, failed: int}> device or browser => how much was tried on it */
    public function triedOn(string $fact): array
    {
        $tried = [];
        foreach ($this->results as $result) {
            foreach (array_filter((array) ($result[$fact] ?? [])) as $value) {
                $tried[$value]['results'] = ($tried[$value]['results'] ?? 0) + 1;
                $tried[$value]['failed'] = ($tried[$value]['failed'] ?? 0) + (int) ($result['status'] === Results::FAILED);
            }
        }
        ksort($tried);

        return $tried;
    }

    /** @return array<string, array{all: int, fixed: int, remaining: int}> class => count; a defect is fixed when it has a commit and passed again */
    public function defectsByClass(): array
    {
        $classes = [];
        foreach (Results::CLASSES as $class) {
            $of = array_filter($this->defects, static fn (array $defect): bool => ($defect['class'] ?? '') === $class);
            $fixed = count(array_filter($of, self::isClosed(...)));
            $classes[$class] = ['all' => count($of), 'fixed' => $fixed, 'remaining' => count($of) - $fixed];
        }

        return $classes;
    }

    /** @param array<string, mixed> $defect */
    public static function isClosed(array $defect): bool
    {
        return !empty($defect['fix']) && str_starts_with($defect['retest'] ?? '', Results::PASSED);
    }

    /** What a market is told of a feature nobody tried there: what the inventory or a result for the whole platform says, never a success. */
    private function standing(string $id): string
    {
        $status = $this->states[$id]['markets']['all'] ?? $this->states[$id]['given'];

        return $status === Results::PASSED || $status === Results::FAILED || $status === 'opened' ? Results::NOT_TESTED : $status;
    }

    /**
     * A failure is never hidden by a success somewhere else. A page that merely opened, and an answer that came from a mock, are said beside
     * the status and do not make it PASSED; a reason written by somebody who read or pressed it says more than that it opened.
     *
     * @param array<string, mixed> $feature
     * @param array<string, array<string, mixed>> $results the latest of each scenario
     * @return array{status: string, given: string, opened: bool, mocked: bool, markets: array<string, string>}
     */
    private function stateOf(array $feature, array $results): array
    {
        $given = match (true) {
            isset($feature['unused']) => Results::NOT_APPLICABLE,
            isset($feature['untestable']) => Results::BLOCKED,
            default => Results::NOT_TESTED,
        };
        $verdicts = [];
        $opened = $mocked = false;
        foreach ($results as $result) {
            $verdict = $result['status'];
            if ($verdict === Results::PASSED && ($result['depth'] ?? 'works') === 'opens') {
                $opened = true;
                $verdict = 'opened';
            } elseif ($verdict === Results::PASSED && !empty($result['mock'])) {
                $mocked = true;
                $verdict = Results::BLOCKED;
            }
            foreach ($result['market'] as $market) {
                $verdicts[$market][] = $verdict;
            }
        }
        $markets = array_map($this->worst(...), $verdicts);
        $status = $markets === [] ? $given : $this->worst(array_values($markets));

        return ['status' => $status === 'opened' ? $given : $status, 'given' => $given, 'opened' => $opened, 'mocked' => $mocked, 'markets' => $markets];
    }

    /** @param list<string> $verdicts */
    private function worst(array $verdicts): string
    {
        foreach ([Results::FAILED, Results::PASSED, Results::BLOCKED, Results::NOT_AUTHORIZED, Results::NOT_APPLICABLE, 'opened'] as $verdict) {
            if (in_array($verdict, $verdicts, true)) {
                return $verdict;
            }
        }

        return Results::NOT_TESTED;
    }
}
