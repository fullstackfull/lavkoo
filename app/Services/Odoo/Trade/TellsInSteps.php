<?php

namespace App\Services\Odoo\Trade;

use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\WriteAnswer;
use Generator;

/** Gives one step away and goes on only when it is done: the engine may hand its answer back, and otherwise the link it left says so. */
trait TellsInSteps
{
    /** @return Generator<int, OdooWrite, mixed, RemoteRef|null> the record of Odoo, or null while the step is not done */
    private function step(OdooScope $scope, Step $step): Generator
    {
        $answer = yield $step->during($this->door->work->eventId);
        if ($answer instanceof WriteAnswer) {
            return $answer->isDone() ? ($answer->ref ?? $step->on()) : null;
        }

        return $step->on() ?? $this->door->links->remoteOf(scope: $scope, local: $step->of(), model: $step->model());
    }
}
