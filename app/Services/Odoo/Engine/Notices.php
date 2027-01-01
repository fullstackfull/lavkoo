<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooConnection;
use App\Models\Odoo\OdooCursor;
use App\Models\Odoo\OdooScopeRow;
use App\Services\Odoo\Contracts\HearsOdoo;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Str;

/**
 * A notice Odoo sends when a record changed (`Send Webhook Notification` of an automation rule). Odoo signs none of them, so nothing it says is believed: it only makes the
 * shop read earlier what it would have read anyway. One that never comes loses nothing.
 */
class Notices
{
    public function __construct(private readonly Installation $installation, private readonly Container $container, private readonly Trail $trail)
    {
    }

    /** The key is shown once; what is kept is its digest. */
    public function open(int $accountId, int $adminId): string
    {
        $key = Str::random(48);
        OdooConnection::query()->updateOrCreate(['account_id' => $accountId], ['notice_key' => hash('sha256', $key)]);
        $this->trail->write('notices_opened', (string) $accountId, adminId: $adminId);

        return $key;
    }

    public function close(int $accountId, int $adminId): void
    {
        OdooConnection::query()->where('account_id', $accountId)->update(['notice_key' => null]);
        $this->trail->write('notices_closed', (string) $accountId, adminId: $adminId);
    }

    /** False when the key opens nothing. */
    public function hint(string $key, string $model): bool
    {
        if (!$this->installation->isOn()) {
            return false;
        }
        $accountId = OdooConnection::query()->where('notice_key', hash('sha256', $key))->value('account_id');
        if ($accountId === null) {
            return false;
        }
        $scopes = OdooScopeRow::query()->where('account_id', $accountId)->where('is_open', true)->pluck('id');
        foreach ($this->hearersOf($model) as $hearer) {
            OdooCursor::query()->whereIn('scope_id', $scopes)->where('domain', $hearer->domain()->value)->where('model', $hearer->model())->update(['hinted_at' => now()]);
        }

        return true;
    }

    /** @return list<HearsOdoo> */
    private function hearersOf(string $model): array
    {
        $hearers = [];
        foreach ($this->container->tagged(HearingRun::HEARERS) as $hearer) {
            /** @var HearsOdoo $hearer */
            $models = [$hearer->model(), ...array_map(static fn (string $child): string => explode(':', $child, 2)[0], $hearer->alsoChangesWith())];
            if (in_array($model, $models, true)) {
                $hearers[] = $hearer;
            }
        }

        return $hearers;
    }
}
