<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** `generate:entity` writes a model, its repository and the interface of it: what it writes has to load, or the first page that names the class falls. */
class AGeneratedEntityLoadsTest extends TestCase
{
    public function test_the_three_classes_load_and_the_repository_holds_its_model(): void
    {
        $home = sys_get_temp_dir() . '/entity-' . bin2hex(random_bytes(6));
        File::makeDirectory($home . '/migrations', recursive: true);
        $this->app->useAppPath($home);
        $this->app->useDatabasePath($home);

        try {
            $this->artisan('generate:entity', ['entity' => 'LoadedProbe'])->assertSuccessful();
            foreach (['Models/LoadedProbe', 'Contracts/Repositories/LoadedProbeRepositoryInterface', 'Repositories/LoadedProbeRepository'] as $file) {
                require $home . '/' . $file . '.php';
            }

            $repository = new \App\Repositories\LoadedProbeRepository(new \App\Models\LoadedProbe());
            $this->assertInstanceOf(\App\Contracts\Repositories\LoadedProbeRepositoryInterface::class, $repository);
        } finally {
            File::deleteDirectory($home);
        }
    }
}
