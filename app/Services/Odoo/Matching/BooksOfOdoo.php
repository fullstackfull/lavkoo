<?php

namespace App\Services\Odoo\Matching;

use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\OdooStoppedHere;
use Illuminate\Contracts\Foundation\Application;
use Throwable;

/** What the books of the company say of a month: how far they are locked, and their profit. It is read only when a person freezes a month, and never written to. */
class BooksOfOdoo
{
    /** `res.company` of Odoo 17 has the first three; 18 and 19 dropped the first and added the last three. */
    private const LOCKS = ['period_lock_date', 'fiscalyear_lock_date', 'tax_lock_date', 'sale_lock_date', 'purchase_lock_date', 'hard_lock_date'];
    /** The `account_type` of the accounts of profit and loss; the last came with Odoo 19, and an unknown one finds nothing in an older one. */
    private const PROFIT_AND_LOSS = ['income', 'income_other', 'expense', 'expense_depreciation', 'expense_direct_cost', 'expense_other'];

    private const NOBODY_IS_THERE = ['engine_off', 'scope_unknown', 'connection_unknown'];

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array{state: string, locks: array<string, string>, profit: ?string, currency: ?string} */
    public function of(OdooScope $scope, MatchingPeriod $period): array
    {
        $nothing = ['state' => 'not_connected', 'locks' => [], 'profit' => null, 'currency' => null];
        if (!$this->app->bound(ReadsOdoo::class)) {
            return $nothing;
        }
        $odoo = $this->app->make(ReadsOdoo::class);
        try {
            $names = array_values(array_filter(self::LOCKS, static fn (string $name): bool => $odoo->has($scope, 'res.company', [$name])));
            $company = $odoo->one($scope, new RemoteRef(model: 'res.company', id: $scope->companyId), [...$names, 'currency_id']);
            $sum = Money::zero();
            foreach ($odoo->all($scope, 'account.move.line', [['parent_state', '=', 'posted'], ['date', '>=', $period->from], ['date', '<=', $period->until], ['account_id.account_type', 'in', self::PROFIT_AND_LOSS]], ['balance']) as $line) {
                $sum = $sum->plus((string) $line->values['balance']);
            }
        } catch (OdooStoppedHere $stopped) {
            return ['state' => in_array($stopped->reason, self::NOBODY_IS_THERE, true) ? 'not_connected' : 'not_read'] + $nothing;
        } catch (Throwable $broken) {
            report($broken);

            return ['state' => 'not_read'] + $nothing;
        }

        return [
            'state' => $company === null ? 'not_read' : 'read',
            'locks' => array_map(strval(...), array_filter(array_intersect_key($company->values ?? [], array_flip($names)))),
            'profit' => $sum->negated()->toStorage(),
            'currency' => is_array($company?->values['currency_id'] ?? null) ? (string) ($company->values['currency_id'][1] ?? '') ?: null : null,
        ];
    }
}
