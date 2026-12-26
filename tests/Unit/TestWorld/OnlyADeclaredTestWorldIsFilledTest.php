<?php

namespace Tests\Unit\TestWorld;

use App\Services\TestWorld\DeclaredTestWorld;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The commands that fill and empty a test world write to thousands of rows, so the one thing that matters most of them is where they refuse to. */
class OnlyADeclaredTestWorldIsFilledTest extends TestCase
{
    public static function placesThatAreNoTestWorld(): array
    {
        return [
            'a live server, even with a declared world' => ['production', 'lavkoo_world', 'lavkoo_world'],
            'an environment nobody has named' => ['', 'lavkoo_world', 'lavkoo_world'],
            'no world declared' => ['staging', '', 'lavkoo_world'],
            'another database than the declared one' => ['staging', 'lavkoo_world', 'lavkoo_live'],
            'a declared database that is not named as a test one' => ['staging', 'shop', 'shop'],
        ];
    }

    #[DataProvider('placesThatAreNoTestWorld')]
    public function test_it_refuses(string $environment, string $declared, string $connected): void
    {
        $this->assertNotNull($this->world()->refusal(environment: $environment, declared: $declared, connected: $connected));
    }

    public function test_the_declared_world_of_a_staging_server_is_filled(): void
    {
        $this->assertNull($this->world()->refusal(environment: 'staging', declared: 'lavkoo_world', connected: 'lavkoo_world'));
    }

    private function world(): DeclaredTestWorld
    {
        return new DeclaredTestWorld(new Application());
    }
}
