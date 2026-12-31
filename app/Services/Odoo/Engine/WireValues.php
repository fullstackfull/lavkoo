<?php

namespace App\Services\Odoo\Engine;

/**
 * Amounts between the shop, where they are decimal strings, and Odoo, whose API carries them as numbers. Nothing is added or compared on the way.
 *
 * A number with a point is written with fifteen figures, which is what a double holds for certain: 0.30000000000000004 is read as 0.3 and 100000.1 as itself.
 */
class WireValues
{
    private const FIGURES = 15;

    private const NUMBERS = ['float', 'monetary'];

    public function __construct(private readonly Shapes $shapes)
    {
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, array<string, mixed>> $shape
     * @return array<string, mixed>
     */
    public static function fromOdoo(array $record, array $shape): array
    {
        foreach ($record as $field => $value) {
            if (is_float($value) || (is_int($value) && in_array($shape[$field]['type'] ?? '', self::NUMBERS, true))) {
                $record[$field] = self::decimal($value);
            }
        }

        return $record;
    }

    /**
     * What is sent: a decimal string becomes a number where the field is one, in the lines of a document too.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     * @throws OdooStoppedHere for a field the server does not have
     */
    public function toOdoo(int $accountId, string $model, array $values): array
    {
        $shape = $this->shapes->of($accountId, $model) ?? throw new OdooStoppedHere('odoo_has_no_such_model', $model);
        foreach ($values as $field => $value) {
            $type = $shape[$field]['type'] ?? throw new OdooStoppedHere('odoo_has_no_such_field', $model . '.' . $field);
            $values[$field] = match (true) {
                is_string($value) && is_numeric($value) && in_array($type, self::NUMBERS, true) => (float) $value,
                is_array($value) && $type === 'one2many' => array_map(
                    // `[0, 0, {…}]` makes a line and `[1, id, {…}]` changes one; the others carry no values.
                    fn (mixed $command): mixed => is_array($command) && is_array($command[2] ?? null) && !array_is_list($command[2])
                        ? [$command[0], $command[1], $this->toOdoo($accountId, (string) $shape[$field]['relation'], $command[2])]
                        : $command,
                    $value,
                ),
                default => $value,
            };
        }

        return $values;
    }

    private static function decimal(int|float $number): string
    {
        $text = sprintf('%.' . self::FIGURES . 'G', $number);
        if (preg_match('/^(-?)(\d)(?:\.(\d+))?E([+-]?\d+)$/', $text, $parts) === 1) {
            $figures = $parts[2] . $parts[3];
            $point = 1 + (int) $parts[4];
            $text = $parts[1] . match (true) {
                $point <= 0 => '0.' . str_repeat('0', -$point) . $figures,
                $point >= strlen($figures) => str_pad($figures, $point, '0'),
                default => substr($figures, 0, $point) . '.' . substr($figures, $point),
            };
        }
        $text = str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;

        return $text === '-0' ? '0' : $text;
    }
}
