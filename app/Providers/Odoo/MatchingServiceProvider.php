<?php

namespace App\Providers\Odoo;

use App\Models\ApprovalRequest;
use App\Services\Odoo\Matching\Proposals;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: the matching and closing centre. */
class MatchingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/matching.php'));
        ApprovalRequest::updated(Proposals::heard(...));
        // Asked every hour, because each company is compared in the early morning of its own days. It ends at once while no company switched it on.
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('odoo:match')->hourlyAt(40)->withoutOverlapping(180)->runInBackground();
        });
    }
}
