<?php

namespace Tests\Support\Odoo;

use Closure;
use DateTimeImmutable;

/** Reads the search language of Odoo: a list in Polish notation, with paths over links. */
final class FakeOdooDomain
{
    /** @var list<mixed> */
    private array $rest;

    /** @param list<mixed> $domain */
    private function __construct(private readonly FakeOdooRecords $db, private readonly FakeOdooEnv $env, private readonly string $model, array $domain)
    {
        $this->rest = $domain;
    }

    /** @param list<mixed> $domain @return Closure(int): bool */
    public static function read(FakeOdooRecords $db, FakeOdooEnv $env, string $model, array $domain): Closure
    {
        $reader = new self($db, $env, $model, $domain);
        $parts = [];
        while ($reader->rest !== []) {
            $parts[] = $reader->part();
        }

        return static function (int $id) use ($parts): bool {
            foreach ($parts as $part) {
                if (!$part($id)) {
                    return false;
                }
            }

            return true;
        };
    }

    /** @return Closure(int): bool */
    private function part(): Closure
    {
        if ($this->rest === []) {
            throw FakeOdooRefusal::broken('Domain is not well formed');
        }
        $next = array_shift($this->rest);
        if ($next === '&' || $next === '|') {
            [$left, $right] = [$this->part(), $this->part()];

            return $next === '&' ? static fn (int $id): bool => $left($id) && $right($id) : static fn (int $id): bool => $left($id) || $right($id);
        }
        if ($next === '!') {
            $inner = $this->part();

            return static fn (int $id): bool => !$inner($id);
        }
        if (!is_array($next) || count($next) !== 3) {
            throw FakeOdooRefusal::broken('Invalid leaf in the domain: ' . json_encode($next));
        }
        [$path, $operator, $value] = array_values($next);
        if (in_array($path, [0, 1], true)) {
            return static fn (int $id): bool => $path === $value;
        }

        return $this->leaf((string) $path, strtolower((string) $operator), $value);
    }

    /** @return Closure(int): bool */
    private function leaf(string $path, string $operator, mixed $value): Closure
    {
        $field = $this->fieldAt($path, $operator, $value);
        if ($operator === 'child_of') {
            return $this->below($path, $field, array_map(intval(...), (array) $value));
        }

        return function (int $id) use ($path, $operator, $value, $field): bool {
            foreach ($this->valuesAt($this->model, $id, explode('.', $path)) as $held) {
                if ($this->compares($held, $operator, $value, $field)) {
                    return !in_array($operator, ['!=', 'not in', 'not like', 'not ilike'], true) || $this->noneIs($id, $path, $operator, $value, $field);
                }
            }

            return false;
        };
    }

    /** It is one of these, or stands anywhere below one of them. @param list<int> $tops @return Closure(int): bool */
    private function below(string $path, FakeOdooField $field, array $tops): Closure
    {
        $model = $field->of ?? ($path === 'id' ? $this->model : throw new FakeOdooDoesNotKnow("child_of on {$path} is not simulated."));
        $parent = $model === 'stock.location' ? 'location_id' : 'parent_id';
        if (!$this->db->shape->has($model, $parent)) {
            throw new FakeOdooDoesNotKnow("child_of over {$model} is not simulated.");
        }

        return function (int $id) use ($path, $model, $parent, $tops): bool {
            foreach ($this->valuesAt($this->model, $id, explode('.', $path)) as $held) {
                for (; is_int($held); $held = $this->db->value($model, $held, $parent)) {
                    if (in_array($held, $tops, true)) {
                        return true;
                    }
                }
            }

            return false;
        };
    }

    /** Over a link with many records, "is not" means that none is. */
    private function noneIs(int $id, string $path, string $operator, mixed $value, FakeOdooField $field): bool
    {
        foreach ($this->valuesAt($this->model, $id, explode('.', $path)) as $held) {
            if (!$this->compares($held, $operator, $value, $field)) {
                return false;
            }
        }

        return true;
    }

    private function fieldAt(string $path, string $operator, mixed $value): FakeOdooField
    {
        $model = $this->model;
        $field = null;
        foreach (explode('.', $path) as $name) {
            $field = $this->db->shape->hasModel($model) ? $this->db->shape->field($model, $name) : null;
            if ($field === null) {
                throw FakeOdooRefusal::broken("Invalid field {$model}.{$name} in " . ($this->db->shape->major() >= 19 ? 'condition' : 'leaf') . " ('{$path}', '{$operator}', " . json_encode($value) . ')');
            }
            $model = (string) $field->of;
        }

        return $field;
    }

    /** @param list<string> $path @return list<mixed> */
    private function valuesAt(string $model, int $id, array $path): array
    {
        $field = $this->db->shape->field($model, $path[0]);
        $held = $this->db->get($this->env, $model, $id, $path[0]);
        if (count($path) === 1) {
            return $field->isMany() ? ($held === [] ? [false] : $held) : [$held];
        }
        $found = [];
        foreach ($field->isMany() ? $held : (is_int($held) ? [$held] : []) as $other) {
            array_push($found, ...$this->valuesAt((string) $field->of, $other, array_slice($path, 1)));
        }

        return $found === [] ? [false] : $found;
    }

    private function compares(mixed $held, string $operator, mixed $value, FakeOdooField $field): bool
    {
        if ($field->of !== null && is_string($value) || $field->of !== null && str_contains($operator, 'like')) {
            $held = is_int($held) ? $this->db->label($this->env, $field->of, $held) : false;
        }
        if ($field->type === 'datetime') {
            return $this->comparesMoments($held, $operator, $value);
        }
        // An empty text is empty, whether it was sent as '' or as false.
        $plain = static fn (mixed $one): mixed => $one === '' || $one === null ? false : $one;
        [$held, $isFigure] = [$plain($held), in_array($field->type, ['float', 'monetary', 'integer'], true)];
        $same = static fn (mixed $one): bool => $isFigure ? abs((float) $held - (float) $one) < 1e-9 : $held === $plain($one);

        return match ($operator) {
            '=' => is_array($value) ? array_filter($value, $same) !== [] : $same($value),
            '!=', '<>' => is_array($value) ? array_filter($value, $same) === [] : !$same($value),
            'in' => array_filter((array) $value, $same) !== [],
            'not in' => array_filter((array) $value, $same) === [],
            '>' => $held !== false && $value !== false && $held > $value,
            '>=' => $held !== false && $value !== false && $held >= $value,
            '<' => $held !== false && $value !== false && $held < $value,
            '<=' => $held !== false && $value !== false && $held <= $value,
            'like' => is_string($held) && $this->isLike($held, "%{$value}%", false),
            'ilike' => is_string($held) && $this->isLike($held, "%{$value}%", true),
            'not like' => !is_string($held) || !$this->isLike($held, "%{$value}%", false),
            'not ilike' => !is_string($held) || !$this->isLike($held, "%{$value}%", true),
            '=like' => is_string($held) && $this->isLike($held, (string) $value, false),
            '=ilike' => is_string($held) && $this->isLike($held, (string) $value, true),
            'parent_of', 'any', 'not any', '=?' => throw new FakeOdooDoesNotKnow("The operator {$operator} is not simulated."),
            default => throw FakeOdooRefusal::broken("Invalid operator {$operator}"),
        };
    }

    /**
     * A moment is kept in millionths. 17.0 and 18.0 compare all of it, so the answered value is not equal to the kept one; 19.0 compares whole seconds,
     * so nothing of that second is "after" it.
     */
    private function comparesMoments(mixed $held, string $operator, mixed $value): bool
    {
        if (!is_string($held) || !is_string($value)) {
            return match ($operator) {
                '=' => $held === $value || ($held === false && $value === null),
                '!=' => is_string($held) !== is_string($value),
                default => false,
            };
        }
        $wholeSeconds = $this->db->shape->major() >= 19;
        $moment = static fn (string $text): string => (new DateTimeImmutable($text))->format($wholeSeconds ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u');
        // A day alone is its first moment, and its last one where the question is "until".
        $value = strlen($value) === 10 ? $value . (in_array($operator, ['<=', '>'], true) ? ' 23:59:59.999999' : ' 00:00:00') : $value;
        $difference = $moment($held) <=> $moment($value);

        return match ($operator) {
            '=' => $difference === 0,
            '!=' => $difference !== 0,
            '>' => $difference > 0,
            '>=' => $difference >= 0,
            '<' => $difference < 0,
            '<=' => $difference <= 0,
            default => throw new FakeOdooDoesNotKnow("The operator {$operator} on a moment is not simulated."),
        };
    }

    private function isLike(string $held, string $pattern, bool $anyCase): bool
    {
        $expression = str_replace(['%', '_'], ['.*', '.'], preg_quote($pattern, '/'));

        return preg_match('/^' . $expression . '$/su' . ($anyCase ? 'i' : ''), $held) === 1;
    }
}
