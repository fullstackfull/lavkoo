<?php

namespace Tests\Feature\Odoo\Matching;

use App\Services\Odoo\Contracts\GivesRowsToMatch;
use Tests\TestCase;

/** The parts that really give their rows, as the application ties them. */
class EveryPartIsNamedTest extends TestCase
{
    public function testEveryKindHasItsOwnPartAndItsNameInEveryLanguage(): void
    {
        $kinds = array_map(static fn (GivesRowsToMatch $source): string => $source->kind(), [...app()->tagged('odoo.matching')]);

        $this->assertNotSame([], $kinds);
        $this->assertSame($kinds, array_values(array_unique($kinds)), 'two parts give one kind, and each would take what the other gave for gone');
        foreach (glob(resource_path('lang/*/new-messages.php')) as $file) {
            $this->assertSame([], array_values(array_filter($kinds, static fn (string $kind): bool => !isset((require $file)["odoo_matching_kind_$kind"]))), $file);
        }
    }
}
