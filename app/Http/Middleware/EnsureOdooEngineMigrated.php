<?php

namespace App\Http\Middleware;

use App\Services\Odoo\Engine\Installation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Until the tables of the engine stand, every page of the shops and Odoo says what to run instead of failing. */
class EnsureOdooEngineMigrated
{
    private const MIGRATION = '2027_07_01_100000_create_the_odoo_engine';

    public function handle(Request $request, Closure $next): Response
    {
        return Installation::isReady() ? $next($request) : response()->view('admin-views.accounting.odoo.not-migrated', ['migration' => self::MIGRATION]);
    }
}
