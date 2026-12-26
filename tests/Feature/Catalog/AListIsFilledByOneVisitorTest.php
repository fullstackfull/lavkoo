<?php

namespace Tests\Feature\Catalog;

use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\TestCase;

/** A list kept for the shop is read from the catalogue once, and what the first visitor read serves whoever waited for it. */
class AListIsFilledByOneVisitorTest extends TestCase
{
    use BuildsStorefrontCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCatalogTables();
    }

    public function test_who_waited_is_given_the_copy_that_was_made_meanwhile(): void
    {
        $language = getDefaultLanguage();
        $read = 0;
        Cache::shouldReceive('get')->with('a-list')->twice()->andReturn(null, [$language => 'made meanwhile']);
        Cache::shouldReceive('lock')->once()->andReturn(new class {
            public function block(int $seconds): bool
            {
                return true;
            }

            public function release(): bool
            {
                return true;
            }
        });
        Cache::shouldReceive('put')->never();

        $list = rememberInTheLanguageRead(key: 'a-list', keptFor: 60, read: function () use (&$read): string {
            $read++;

            return 'read again';
        });

        $this->assertSame(['made meanwhile', 0], [$list, $read]);
    }

    public function test_the_turn_is_given_back_when_the_reading_fails(): void
    {
        $asked = 0;
        $read = static function () use (&$asked): string {
            return ++$asked === 1 ? throw new \RuntimeException('the catalogue did not answer') : 'the list';
        };

        try {
            rememberInTheLanguageRead(key: 'another-list', keptFor: 60, read: $read);
            $this->fail('the failure is not hidden');
        } catch (\RuntimeException) {
        }

        $this->assertSame('the list', rememberInTheLanguageRead(key: 'another-list', keptFor: 60, read: $read));
        $this->assertSame('the list', rememberInTheLanguageRead(key: 'another-list', keptFor: 60, read: $read));
        $this->assertSame(2, $asked);
    }
}
