<?php

namespace Tests\Support\Odoo;

use App\Services\Odoo\Engine\HearingRun;
use Closure;
use Illuminate\Container\Container;

/** For a test of the engine with a hearer of its own: the hearers of the parts read the same models, and would want their tables in its small world. */
trait HearsAlone
{
    protected function onlyHears(string ...$hearers): void
    {
        $name = HearingRun::HEARERS;
        Closure::bind(function () use ($name, $hearers): void {
            $this->tags[$name] = $hearers;
        }, $this->app, Container::class)();
    }
}
