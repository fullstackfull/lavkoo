<?php

namespace Tests\Support\Odoo;

final readonly class FakeOdooField
{
    /** @param list<string> $options */
    private function __construct(
        public string $name,
        public string $type,
        public ?string $of,
        public ?string $inverse,
        public array $options,
        public bool $isWorkedOut,
        public ?string $related,
        public bool $isRequired,
        public bool $isPerCompany,
    ) {
    }

    /** `many2one:res.partner!`, `one2many:sale.order.line:order_id`, `monetary*`, `char~product_tmpl_id.name`: how shape.py writes a field down. */
    public static function read(string $name, string $written): self
    {
        $isPerCompany = str_ends_with($written, '@');
        $written = rtrim($written, '@');
        $isRequired = str_ends_with($written, '!');
        $written = rtrim($written, '!');
        [$written, $related] = array_pad(explode('~', $written, 2), 2, null);
        $isWorkedOut = str_ends_with($written, '*');
        $written = rtrim($written, '*');
        [$type, $of, $inverse] = array_pad(explode(':', $written, 3), 3, null);
        $isSelection = $type === 'selection';

        return new self($name, $type, $isSelection ? null : $of, $isSelection ? null : ($inverse ?: null), $isSelection ? explode('|', (string) $of) : [], $isWorkedOut, $related, $isRequired, $isPerCompany);
    }

    public function isMany(): bool
    {
        return $this->type === 'one2many' || $this->type === 'many2many';
    }

    public function empty(): mixed
    {
        return match (true) {
            $this->isMany() => [],
            in_array($this->type, ['float', 'monetary'], true) => 0.0,
            $this->type === 'integer' => 0,
            default => false,
        };
    }
}
