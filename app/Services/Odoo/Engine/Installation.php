<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooInstallation;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Who this shop is towards every Odoo, and the one switch of the whole engine. While it is off nothing is kept and nobody is called. */
class Installation
{
    /** Without the letters and figures that are read for one another. */
    private const LETTERS = 'ABCDEFGHJKMNPQRSTVWXYZ23456789';

    private static bool $ready = false;

    public function __construct(private readonly Trail $trail)
    {
    }

    public function isOn(): bool
    {
        return $this->row()?->is_on === true;
    }

    /** Null while nobody ever opened the centre, and on a host whose migrations have not run. */
    public function row(): ?OdooInstallation
    {
        // The host's own switch is asked first: with it off, as shipped, a sale costs no query for this.
        if (!config('odoo.enabled') || !self::isReady()) {
            return null;
        }

        return OdooInstallation::query()->first();
    }

    /** Asked of the database until it answers yes, and not again: a sale would pay for the question every time. */
    public static function isReady(): bool
    {
        return self::$ready = self::$ready || Schema::hasTable('odoo_installations');
    }

    /** For tests, which build and drop their tables. */
    public static function forget(): void
    {
        self::$ready = false;
    }

    public function rowOrNew(): OdooInstallation
    {
        return OdooInstallation::query()->first() ?? OdooInstallation::query()->create([
            'uuid' => (string) Str::uuid(),
            'code' => implode('', array_map(static fn (): string => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], range(1, 5))),
            'home' => self::home(),
        ]);
    }

    /** Whether this database was brought to another address since: a copy for tests must not write into the books of the shop it was copied from. */
    public function hasMoved(): bool
    {
        $row = $this->row();

        return $row !== null && !hash_equals($row->home, self::home());
    }

    /** A person says that the shop itself moved to its new address and that this is not a copy of it. */
    public function settleHere(int $adminId): void
    {
        $this->rowOrNew()->update(['home' => self::home()]);
        $this->trail->write('shop_settled', (string) parse_url((string) config('app.url'), PHP_URL_HOST), adminId: $adminId);
    }

    public function turn(bool $isOn, int $adminId, string $reason): void
    {
        $row = $this->rowOrNew();
        if ($row->is_on !== $isOn) {
            $row->update(['is_on' => $isOn]);
            $this->trail->write($isOn ? 'engine_on' : 'engine_off', adminId: $adminId, reason: $reason);
        }
    }

    private static function home(): string
    {
        return hash('sha256', strtolower((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: config('app.url'))));
    }
}
