<?php

namespace App\Services\Odoo\Engine;

use App\Services\Odoo\Contracts\HearsOdoo;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * Everyone who takes something in from Odoo, in the order the parts named them.
 *
 * The place in the walk and the outcome of a record are kept by domain and model. Of two hearers of the same two, the second would find everything read and hear nothing, so
 * they are refused.
 */
class Hearers
{
    public const TAG = 'odoo.hears';

    public function __construct(private readonly Container $container)
    {
    }

    /** @return list<HearsOdoo> */
    public function all(): array
    {
        $hearers = [];
        foreach ($this->container->tagged(self::TAG) as $hearer) {
            /** @var HearsOdoo $hearer */
            $of = $hearer->domain()->value . ' ' . $hearer->model();
            if (isset($hearers[$of])) {
                throw new LogicException("Two hear '{$of}': " . $hearers[$of]::class . ' and ' . $hearer::class . '.');
            }
            $hearers[$of] = $hearer;
        }

        return array_values($hearers);
    }
}
