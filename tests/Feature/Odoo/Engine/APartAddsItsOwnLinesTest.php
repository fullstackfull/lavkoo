<?php

namespace Tests\Feature\Odoo\Engine;

use App\Console\ScheduleDefinition;
use App\Services\Odoo\Contracts\RunsByTheClock;
use App\Services\Odoo\Documents\Register\FinancialEventRegister;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/** A part of Odoo puts its commands on the clock and its pages into the sidebar from its own provider, and edits no file of the others. */
class APartAddsItsOwnLinesTest extends TestCase
{
    public function test_a_command_of_a_part_is_on_the_clock_wherever_the_plan_is_read(): void
    {
        $this->app->instance('test.clock', new class implements RunsByTheClock {
            public function putOn(Schedule $schedule): void
            {
                $schedule->command('odoo:of-a-part')->dailyAt('03:25');
            }
        });
        $this->app->tag(['test.clock'], RunsByTheClock::TAG);
        $schedule = new Schedule();
        ScheduleDefinition::define($schedule);

        $this->assertCount(1, array_filter($schedule->events(), static fn ($event): bool => str_contains((string) $event->command, 'odoo:of-a-part')));
    }

    public function test_the_amount_of_an_approval_is_said_to_move_nothing(): void
    {
        $this->assertNotNull(app(FinancialEventRegister::class)->whyNothingMovesIn('odoo_approvals'));
    }
}
