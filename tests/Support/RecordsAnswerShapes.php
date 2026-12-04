<?php

namespace Tests\Support;

/**
 * The SHAPE of a JSON answer: every key path it carries and the type at each, and not one value.
 *
 * A shape rather than a recorded body, for three reasons. A body changes when a seed changes, so a golden body is a test that
 * fails for reasons nobody cares about; a body carries a customer's name, an address and a reference, so a golden body is
 * personal data in the repository; and a body cannot be compared usefully -- two bodies differ in a hundred places and the one
 * that matters is the key that disappeared. A shape differs in exactly the places the contract differs.
 *
 * A list is one shape, the MERGE of its elements' shapes, with a key that only some elements carry marked optional by `?`. That
 * is what an app has to be able to read: a list whose third row has a null where the first had a number is a list the app's
 * parser must survive, and recording only the first row would hide it.
 */
trait RecordsAnswerShapes
{
    /** The shape of one decoded answer. @param mixed $value */
    protected function shapeOf($value): mixed
    {
        if (is_array($value)) {
            return array_is_list($value) ? ['[]' => $this->mergedShapeOf($value)] : $this->shapeOfObject($value);
        }

        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'bool',
            is_int($value) => 'int',
            is_float($value) => 'float',
            is_string($value) => 'string',
            default => 'unknown',
        };
    }

    /** @param array<string, mixed> $object @return array<string, mixed> */
    private function shapeOfObject(array $object): array
    {
        $shape = [];

        foreach ($object as $key => $value) {
            $shape[(string) $key] = $this->shapeOf($value);
        }

        ksort($shape);

        return $shape;
    }

    /** Every element of a list folded into one shape: a key some elements lack is marked `?`, and two types at one key are both named. @param list<mixed> $list */
    private function mergedShapeOf(array $list): mixed
    {
        if ($list === []) {
            return 'empty';
        }

        $merged = null;

        foreach ($list as $element) {
            $merged = $merged === null ? $this->shapeOf($element) : $this->mergeTwoShapes($merged, $this->shapeOf($element));
        }

        return $merged;
    }

    /**
     * @param mixed $left
     * @param mixed $right
     */
    private function mergeTwoShapes($left, $right): mixed
    {
        // One element answers an object here and a scalar -- in practice a null or an empty list -- there. Both are kept: the
        // object's own keys, so a change inside it is still noticed, and the alternative beside them under `(or)`, because an
        // app that reads the object without allowing for the null is the bug this records.
        if (is_array($left) !== is_array($right)) {
            $left = is_array($left) ? $left : ['(or)' => $left];
            $right = is_array($right) ? $right : ['(or)' => $right];
        }

        if (is_array($left) && is_array($right)) {
            $keys = array_values(array_unique([...array_keys($left), ...array_keys($right)]));
            $merged = [];

            foreach ($keys as $key) {
                $inBoth = array_key_exists($key, $left) && array_key_exists($key, $right);
                $name = $inBoth || str_ends_with((string) $key, '?') ? (string) $key : $key . '?';
                $merged[$name] = $inBoth
                    ? $this->mergeTwoShapes($left[$key], $right[$key])
                    : ($left[$key] ?? $right[$key]);
            }

            ksort($merged);

            return $merged;
        }

        if ($left === $right) {
            return $left;
        }

        $both = array_unique([...explode('|', (string) $left), ...explode('|', (string) $right)]);
        sort($both);

        return implode('|', $both);
    }

    /** The key paths of a shape, flattened, so a difference can be named rather than printed as two trees. @return list<string> */
    protected function pathsOf(mixed $shape, string $prefix = ''): array
    {
        if (!is_array($shape)) {
            return [$prefix === '' ? $shape : $prefix . ': ' . $shape];
        }

        $paths = [];

        foreach ($shape as $key => $value) {
            $paths = [...$paths, ...$this->pathsOf($value, $prefix === '' ? (string) $key : $prefix . '.' . $key)];
        }

        return $paths;
    }
}
