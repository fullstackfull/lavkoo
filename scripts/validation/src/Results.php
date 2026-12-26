<?php

namespace Lavkoo\Validation;

use InvalidArgumentException;

/**
 * What the test runs found, one JSON object to a line, so that several workers can add to it and git can join what they added.
 *
 * `results/<area>.jsonl` holds what was tried and judged, `defects.jsonl` what was wrong, and `reached/<area>.jsonl` which addresses a run
 * went through. The last is not a judgement: nothing becomes PASSED because it was reached.
 */
final class Results
{
    public const FOLDER = 'docs/final-validation';

    public const NOT_TESTED = 'NOT TESTED';

    public const PASSED = 'PASSED';

    public const FAILED = 'FAILED';

    public const BLOCKED = 'BLOCKED — EXTERNAL DEPENDENCY';

    public const NOT_AUTHORIZED = 'NOT AUTHORIZED';

    public const NOT_APPLICABLE = 'NOT APPLICABLE — WITH REASON';

    public const STATUSES = [self::PASSED, self::FAILED, self::BLOCKED, self::NOT_AUTHORIZED, self::NOT_APPLICABLE, self::NOT_TESTED];

    public const CLASSES = ['P0', 'P1', 'P2', 'P3', 'UX', 'Performance', 'Compatibility', 'Security', 'Financial'];

    public const MARKETS = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM', 'EG', 'SY'];

    /** `opens` says that a page or an address was opened and nothing was wrong with it, which is less than that it works. */
    public const DEPTHS = ['works', 'opens'];

    public function __construct(private readonly string $root)
    {
    }

    /**
     * @param array<string, mixed> $result features (ids or `kind:key`), scenario, market, role, expected, actual, evidence, status; and as
     *                                     they apply: defect, fix, retest, browser, device, mock, provider, depth, sha
     */
    public function add(string $area, array $result): void
    {
        $this->append('results/' . self::nameOf($area) . '.jsonl', self::checked($result + ['at' => gmdate('Y-m-d\TH:i:s\Z')]));
    }

    /**
     * A defect, or what is new about one: a later line with the same id adds to the first (`fix`, `retest`).
     *
     * @param array<string, mixed> $defect id, class, title, reproduced, cause, markets, surfaces, fix, retest
     */
    public function defect(array $defect): void
    {
        if (!preg_match('/^DEF-[A-Z0-9]+-\d+$/', (string) ($defect['id'] ?? ''))) {
            throw new InvalidArgumentException('A defect has an id like DEF-ADMIN-07.');
        }
        if (isset($defect['class']) && !in_array($defect['class'], self::CLASSES, true)) {
            throw new InvalidArgumentException('The class of a defect is one of ' . implode(', ', self::CLASSES) . '.');
        }
        $this->append('defects.jsonl', $defect + ['at' => gmdate('Y-m-d\TH:i:s\Z')]);
    }

    /** @return list<array<string, mixed>> oldest first */
    public function all(): array
    {
        $results = [];
        foreach (glob($this->root . '/' . self::FOLDER . '/results/*.jsonl') as $file) {
            foreach (self::lines($file) as $number => $result) {
                $results[] = self::checked($result, basename($file) . ' line ' . ($number + 1)) + ['area' => basename($file, '.jsonl')];
            }
        }
        usort($results, static fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return $results;
    }

    /** @return array<string, array<string, mixed>> by id */
    public function defects(): array
    {
        $file = $this->root . '/' . self::FOLDER . '/defects.jsonl';
        $lines = is_file($file) ? self::lines($file) : [];
        usort($lines, static fn (array $a, array $b): int => ($a['at'] ?? '') <=> ($b['at'] ?? ''));
        $defects = [];
        foreach ($lines as $line) {
            $defects[$line['id']] = array_merge($defects[$line['id']] ?? [], $line);
        }
        ksort($defects, SORT_NATURAL);

        return $defects;
    }

    /** @return array<string, int> feature id => how many times any run went through it */
    public function reached(): array
    {
        $reached = [];
        foreach (glob($this->root . '/' . self::FOLDER . '/reached/*.jsonl') as $file) {
            foreach (self::lines($file) as $line) {
                $reached[$line['feature']] = ($reached[$line['feature']] ?? 0) + (int) $line['times'];
            }
        }

        return $reached;
    }

    public static function nameOf(string $area): string
    {
        return preg_match('/^[a-z0-9][a-z0-9-]*$/', $area) ? $area : throw new InvalidArgumentException('An area is written in small letters, digits and hyphens.');
    }

    /** @return list<array<string, mixed>> */
    private static function lines(string $file): array
    {
        $lines = array_values(array_filter(array_map('trim', file($file)), static fn (string $line): bool => $line !== ''));

        return array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), $lines);
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private static function checked(array $result, string $where = 'The result'): array
    {
        foreach (['features', 'scenario', 'market', 'status', 'at'] as $field) {
            if (empty($result[$field])) {
                throw new InvalidArgumentException("$where has no `$field`.");
            }
        }
        if (!in_array($result['status'], self::STATUSES, true)) {
            throw new InvalidArgumentException("$where has a status that is not one of the six: {$result['status']}.");
        }
        if (!in_array($result['depth'] ?? 'works', self::DEPTHS, true)) {
            throw new InvalidArgumentException("$where has a depth that is neither `works` nor `opens`.");
        }
        foreach (['PASSED' => ['actual', 'evidence'], 'FAILED' => ['actual', 'evidence'], self::BLOCKED => ['actual'], self::NOT_AUTHORIZED => ['actual'], self::NOT_APPLICABLE => ['actual']][$result['status']] ?? [] as $field) {
            if (in_array($result[$field] ?? null, [null, '', []], true)) {
                throw new InvalidArgumentException("$where says {$result['status']} and has no `$field`.");
            }
        }
        $result['market'] = is_array($result['market']) ? array_values($result['market']) : explode(',', $result['market']);
        if (array_diff($result['market'], self::MARKETS, ['all']) !== []) {
            throw new InvalidArgumentException("$where names a market that is not one of " . implode(', ', self::MARKETS) . ', or `all` for what belongs to the platform.');
        }
        $result['features'] = array_map(static function (string $feature): string {
            [$kind, $key] = explode(':', $feature, 2) + [1 => null];

            return $key !== null && isset(Feature::KINDS[$kind]) ? Feature::id($kind, $key) : $feature;
        }, (array) $result['features']);

        return $result;
    }

    /** @param array<string, mixed> $line */
    private function append(string $file, array $line): void
    {
        $path = $this->root . '/' . self::FOLDER . '/' . $file;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        $written = json_encode($line, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        file_put_contents($path, preg_replace('/\+(966|971|965|974|973|968|20|963)\d{7,10}(?!\d)/', '+$1…', $written) . "\n", FILE_APPEND | LOCK_EX);
    }
}
