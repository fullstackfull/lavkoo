<?php

namespace App\Providers\Odoo;

use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\WeighsChanges;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Engine\ChangesOfBoth;
use App\Services\Odoo\Engine\EngineMoney;
use App\Services\Odoo\Engine\Links;
use App\Services\Odoo\Engine\Outbox;
use App\Services\Odoo\Engine\Policies;
use App\Services\Odoo\Engine\Reader;
use App\Services\Odoo\Engine\References;
use App\Services\Odoo\Engine\ScopeBook;
use App\Services\Odoo\Engine\WorkAtHand;
use App\Services\Odoo\Engine\Writer;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: connections, scopes, policies, links, outbox and inbox, cursors, the centre itself. */
class EngineServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        Scopes::class => ScopeBook::class,
        PolicyBook::class => Policies::class,
        LinkBook::class => Links::class,
        NamesReferences::class => References::class,
        WeighsChanges::class => ChangesOfBoth::class,
        ShopOutbox::class => Outbox::class,
        ReadsOdoo::class => Reader::class,
        WritesToOdoo::class => Writer::class,
    ];

    /** @var list<class-string> */
    public array $singletons = [WorkAtHand::class];

    public function register(): void
    {
        $this->app->tag([EngineMoney::class], 'odoo.financial_events');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/engine.php'));
        Route::prefix('api')->group(base_path('routes/rest_api/odoo_notices.php'));
    }
}
