<?php

namespace App\Services\Odoo\Engine;

use App\Services\Odoo\Contracts\DeclaresOdooWrites;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Data\OdooOperation;
use Illuminate\Contracts\Container\Container;
use LogicException;

/** Every write there is. What the parts did not declare cannot be sent, whoever asks for it. */
class WriteRegister
{
    public const TAG = 'odoo.writes';

    /** What would delete, or would let a caller name a method of its own. */
    private const NEVER = ['unlink', 'execute', 'execute_kw', 'sudo', 'with_user', 'with_context', 'browse', 'load', 'toggle_active', 'copy'];

    /** @var array<string, OdooOperation>|null */
    private ?array $operations = null;

    public function __construct(private readonly Container $container)
    {
    }

    public function of(OdooWrite $write): ?OdooOperation
    {
        $operation = $this->all()[$write->name()] ?? null;

        return $operation !== null && $operation->domain === $write->domain() && $operation->model === $write->model() && $operation->method === $write->method() ? $operation : null;
    }

    /** @return array<string, OdooOperation> by name */
    public function all(): array
    {
        if ($this->operations !== null) {
            return $this->operations;
        }
        $operations = [];
        foreach ($this->container->tagged(self::TAG) as $part) {
            /** @var DeclaresOdooWrites $part */
            foreach ($part->operations() as $operation) {
                if (isset($operations[$operation->name])) {
                    throw new LogicException("The write '{$operation->name}' is declared twice.");
                }
                if (in_array($operation->method, self::NEVER, true) || str_starts_with($operation->method, '_')) {
                    throw new LogicException("'{$operation->method}' is not a method the shop may call in Odoo.");
                }
                $operations[$operation->name] = $operation;
            }
        }

        return $this->operations = $operations;
    }
}
