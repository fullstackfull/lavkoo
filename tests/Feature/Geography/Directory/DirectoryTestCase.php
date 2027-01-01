<?php

namespace Tests\Feature\Geography\Directory;

use Tests\Support\BuildsAddressSchema;
use Tests\Support\InventsAWorld;
use Tests\TestCase;

abstract class DirectoryTestCase extends TestCase
{
    use BuildsAddressSchema;
    use InventsAWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAddressSchema();
        $this->raiseTheDirectory();
    }
}
