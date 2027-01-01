<?php

namespace App\Http\Middleware;

use App\Services\Odoo\Expenses\ExpenseSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The pages of the expenses are not there while they are switched off, and neither are those of a part of them. */
final readonly class ExpensesAreSwitchedOn
{
    public function __construct(private ExpenseSettings $settings)
    {
    }

    public function handle(Request $request, Closure $next, string $switch = ExpenseSettings::ENTRY): Response
    {
        abort_unless($this->settings->isOn(switch: $switch), 404);

        return $next($request);
    }
}
