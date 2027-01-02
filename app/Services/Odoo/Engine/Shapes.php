<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooShape;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooClient;

/** Which models and fields a server has, as it says itself. Kept for a day: a module that was put in or taken out is seen by then, or at once when a person looks again. */
class Shapes
{
    private const ATTRIBUTES = ['type', 'relation', 'required', 'readonly', 'string', 'store'];

    private const HOURS_KEPT = 24;

    public function __construct(private readonly Line $line)
    {
    }

    /**
     * @return array<string, array<string, mixed>>|null the fields by name, or null where the server has no such model
     * @throws OdooStoppedHere when the server did not say
     */
    public function of(int $accountId, string $model, bool $askAgain = false): ?array
    {
        $kept = OdooShape::query()->where('account_id', $accountId)->where('model', $model)->first();
        if (!$askAgain && $kept?->read_at !== null && $kept->read_at->gt(now()->subHours(self::HOURS_KEPT))) {
            return $kept->is_there ? $kept->fields : null;
        }

        $answer = $this->line->call($accountId, static fn (OdooClient $client, SalesChannelAccount $account) => $client->shapeOf($account, $model, self::ATTRIBUTES));
        $isThere = $answer->ok() && is_array($answer->value) && $answer->value !== [];
        if (!$isThere && Line::reasonOf($answer) !== 'odoo_has_no_such_model') {
            throw new OdooStoppedHere($answer->ok() ? 'odoo_answer_could_not_be_read' : Line::reasonOf($answer), $model);
        }
        $fields = $isThere ? array_map(static fn (array $field): array => array_intersect_key($field, array_flip(self::ATTRIBUTES)), array_filter($answer->value, 'is_array')) : null;
        OdooShape::query()->updateOrCreate(['account_id' => $accountId, 'model' => $model], ['is_there' => $isThere, 'fields' => $fields, 'read_at' => now()]);

        return $fields;
    }

    public function forget(int $accountId): void
    {
        OdooShape::query()->where('account_id', $accountId)->delete();
    }
}
