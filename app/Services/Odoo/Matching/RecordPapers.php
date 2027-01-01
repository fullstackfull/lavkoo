<?php

namespace App\Services\Odoo\Matching;

use App\Models\Admin;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\SalesChannelAccount;
use App\Services\Approvals\ApprovalAccess;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * "Documents and matching" on the page of a record: what was compared of it, as it was kept. Opening a page asks nothing of Odoo.
 */
class RecordPapers
{
    /** The page of a record here, by the type its number is known under. */
    private const PAGES = ['order' => 'admin.orders.details', 'purchase_order' => 'admin.marketplace.purchase-orders.show', 'vendor_settlement' => 'admin.marketplace.settlements.show'];

    public function __construct(private readonly Application $app, private readonly MatchingScopes $scopes, private readonly MatchingBoard $board, private readonly ApprovalAccess $access)
    {
    }

    /** @return Collection<int, MatchingItem>|null null where nothing is shown at all: it is off, or it is not for this employee */
    public function of(string $type, int|string $record): ?Collection
    {
        $reader = auth('admin')->user();
        if (!$this->app->bound(Scopes::class) || !$reader instanceof Admin || !$this->scopes->isShownAnywhere() || !$this->access->holdsAny(admin: $reader, modules: [Proposals::MODULE])) {
            return null;
        }
        $shown = array_keys(array_filter($this->scopes->visibleTo($reader, Proposals::MODULE), fn (OdooScope $scope): bool => $this->scopes->isOn($scope, 'shows_on_records')));

        return $shown === [] ? null : $this->board->speakingOf($type, (string) $record, $shown);
    }

    /** @param array<string, mixed> $record one kept record */
    public function pageHere(array $record): ?string
    {
        $page = self::PAGES[$record['local']['type'] ?? ''] ?? null;

        return $page !== null && Route::has($page) ? route($page, $record['local']['id']) : null;
    }

    /** The document itself in Odoo, for whoever has an account there. @param array<string, mixed> $record */
    public function pageInOdoo(OdooScope $scope, array $record): ?string
    {
        $address = isset($record['remote']) ? rtrim((string) (SalesChannelAccount::query()->find($scope->accountId)?->settings['base_url'] ?? ''), '/') : '';

        return str_starts_with($address, 'https://') ? $address . '/mail/view?' . http_build_query(['model' => $record['remote']['model'], 'res_id' => $record['remote']['id']]) : null;
    }
}
