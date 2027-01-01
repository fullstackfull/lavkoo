<?php

namespace Tests\Support\Concurrency;

use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Engine\Outbox;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Odoo\Engine\WriteRegister;
use Tests\Support\Odoo\OdooInATable;
use Tests\Support\Odoo\OnePartner;

/** The operations of tests/Feature/Odoo/Engine/TwoAtOnceTest.php. */
final class OdooEngineOperations
{
    /**
     * @param array{host: string, scope?: int, lose_the_answer?: bool} $args with a scope one write goes through the door, and without one the outbox is worked
     * @return array<string, mixed>
     */
    public static function tell(array $args): array
    {
        config(['odoo.enabled' => true, 'odoo.external_writes_enabled' => true, 'odoo.rate_limits.default.max' => 100000]);
        app()->tag([OnePartner::class], [WriteRegister::TAG, Outbox::TELLERS]);
        $odoo = (new OdooInATable($args['host']))->listen();
        $odoo->beforeAnswer = static fn () => usleep(random_int(1000, 40000));
        $odoo->nextWrites = ($args['lose_the_answer'] ?? false) ? ['lost_after'] : [];
        if (!isset($args['scope'])) {
            return app(TellingRun::class)->run();
        }

        return ['result' => app(WritesToOdoo::class)->perform(app(Scopes::class)->byId($args['scope']), OnePartner::write('7'))->result->value];
    }
}
