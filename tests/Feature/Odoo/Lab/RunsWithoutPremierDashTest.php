<?php

namespace Tests\Feature\Odoo\Lab;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Finder\Finder;
use Tests\Support\Odoo\PlainOdooWrite;
use Tests\Support\Odoo\StandsOnFakeOdoo;
use Tests\TestCase;

/** Code was copied from that project by the owner's leave. The project itself may be gone tomorrow, and nothing here may notice. */
class RunsWithoutPremierDashTest extends TestCase
{
    use StandsOnFakeOdoo;

    public function test_no_code_setting_or_package_names_it(): void
    {
        $files = Finder::create()->files()->in(array_map(base_path(...), ['app', 'bootstrap', 'config', 'database', 'Modules', 'resources/assets', 'resources/views', 'routes', 'scripts', '.github']))
            ->exclude(['cache', 'node_modules'])->ignoreDotFiles(false)->name(['*.php', '*.js', '*.vue', '*.json', '*.yml', '*.yaml', '*.sh', '*.py'])->contains('/premier[-_ ]?dash/i');
        $named = array_map(static fn (\SplFileInfo $file): string => $file->getPathname(), iterator_to_array($files, false));
        foreach (['composer.json', 'composer.lock', 'package.json', '.env.example'] as $file) {
            if (is_file(base_path($file)) && preg_match('/premier[-_ ]?dash/i', (string) file_get_contents(base_path($file))) === 1) {
                $named[] = $file;
            }
        }

        $this->assertSame([], $named);
    }

    public function test_reading_and_writing_call_the_server_of_the_connection_and_nobody_else(): void
    {
        $scope = $this->standOnFakeOdoo();
        $create = new OdooOperation(name: 'lab.create_partner', domain: OdooDomain::Partners, model: 'res.partner', method: 'create');
        $this->declareOdooWrites($create);
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::Both);
        Http::preventStrayRequests();

        $this->assertNotEmpty(iterator_to_array(app(ReadsOdoo::class)->all($scope, 'res.partner', [], ['name']), false));
        $write = new PlainOdooWrite($create, new LocalRef('customer', '1'), ['name' => 'Somebody', 'ref' => 'R-1'], [['ref', '=', 'R-1']], ['name' => 'Somebody']);
        $this->assertTrue(app(WritesToOdoo::class)->perform($scope, $write)->isDone());

        $hosts = Http::recorded()->map(static fn (array $pair): string => (string) parse_url($pair[0] instanceof Request ? $pair[0]->url() : '', PHP_URL_HOST))->unique()->values()->all();
        $this->assertCount(1, $hosts);
    }
}
