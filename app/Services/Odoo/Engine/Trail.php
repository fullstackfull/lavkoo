<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooTrailLine;

/** Who changed what of the connection, with what it was before. Keys and passwords are named and never written. */
class Trail
{
    private const HIDDEN = ['api_key', 'password', 'secret', 'token'];

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function write(string $what, string $of = '', ?array $before = null, ?array $after = null, ?int $adminId = null, ?int $scopeId = null, ?string $reason = null): void
    {
        OdooTrailLine::query()->create([
            'scope_id' => $scopeId, 'admin_id' => $adminId, 'what' => $what, 'of' => $of,
            'before' => self::withoutSecrets($before), 'after' => self::withoutSecrets($after), 'reason' => $reason === null ? null : mb_substr($reason, 0, 190),
        ]);
    }

    /** @param array<string, mixed>|null $values */
    private static function withoutSecrets(?array $values): ?array
    {
        return $values === null ? null : array_replace($values, array_fill_keys(array_intersect(array_keys($values), self::HIDDEN), '***'));
    }
}
