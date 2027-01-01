<?php

namespace App\Providers\Odoo;

use App\Console\Commands\Odoo\WriteExpenseDraftsOfContracts;
use App\Services\Odoo\Expenses\ExpenseEvents;
use App\Services\Odoo\Expenses\ExpenseRows;
use App\Services\Odoo\Expenses\HearsBills;
use App\Services\Odoo\Expenses\HearsEmployeeExpenses;
use App\Services\Odoo\Expenses\TellsExpenses;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: running costs of a shop. */
class ExpensesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([TellsExpenses::class], 'odoo.tells');
        $this->app->tag([TellsExpenses::class], 'odoo.writes');
        $this->app->tag([HearsBills::class, HearsEmployeeExpenses::class], 'odoo.hears');
        $this->app->tag([ExpenseEvents::class], 'odoo.financial_events');
        $this->app->tag([ExpenseRows::class], 'odoo.matching');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/expenses.php'));
        Route::prefix('api')->group(base_path('routes/rest_api/platform_admin_expenses.php'));

        $this->commands([WriteExpenseDraftsOfContracts::class]);
        // Asked every day and answered with nothing while the contracts are switched off.
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(WriteExpenseDraftsOfContracts::class)->dailyAt('03:25')->withoutOverlapping()->onOneServer();
        });
    }
}
