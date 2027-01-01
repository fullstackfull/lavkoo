<?php

namespace App\Http\Controllers\Admin\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Exceptions\ExpenseRefusedException;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Expenses\ExpenseAccess;
use Closure;
use Illuminate\Http\RedirectResponse;

/** What the pages of the expenses share: who is asking, and how a refusal is said. */
abstract class ExpensePagesController extends Controller
{
    protected function admin(): Admin
    {
        return auth('admin')->user();
    }

    protected function mustBeAbleTo(ExpenseAbility $ability): void
    {
        abort_unless(app(ExpenseAccess::class)->may(admin: $this->admin(), ability: $ability), 403);
    }

    /** @param Closure(): mixed $act where it answers with an address the reader goes there, else back to the page */
    protected function attempt(Closure $act, string $done): RedirectResponse
    {
        try {
            $answer = $act();
        } catch (ExpenseRefusedException $refused) {
            SafeToast::error(translate('expense_nothing_was_changed'), $refused->said());

            return back()->withInput();
        }
        SafeToast::success(translate($done));

        return $answer instanceof RedirectResponse ? $answer : back();
    }
}
