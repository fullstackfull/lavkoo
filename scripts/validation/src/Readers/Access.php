<?php

namespace Lavkoo\Validation\Readers;

use App\Services\Marketplace\SellerPermissionService;
use App\Services\Staff\EmployeeRoleModules;
use Illuminate\Support\Facades\Route;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Tree;

/** Who may do what: the rights of the panel, of a shop's staff and of the platform owner's phone, and the modules the platform is made of. */
final class Access
{
    public function __construct(private readonly Tree $tree)
    {
    }

    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        $features = [];
        foreach (EmployeeRoleModules::all() as $module) {
            $features[] = Feature::of(kind: 'permission', surface: 'admin', key: 'employee ' . $module, name: 'Employee may: ' . Feature::words($module), source: 'app/Services/Staff/EmployeeRoleModules.php', facts: ['role' => 'employee']);
        }
        foreach (app(SellerPermissionService::class)->allKeys() as $permission) {
            $features[] = Feature::of(kind: 'permission', surface: 'vendor', key: 'staff ' . $permission, name: 'Shop staff may: ' . Feature::words($permission), source: 'app/Services/Marketplace/SellerPermissionService.php', facts: ['role' => 'staff of a shop']);
        }
        array_push($features, ...$this->capabilities(), ...$this->modules());

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function capabilities(): array
    {
        $names = [];
        foreach (Route::getRoutes() as $route) {
            foreach (array_filter((array) $route->middleware(), 'is_string') as $guard) {
                if (preg_match('/^platform_admin_can:([\w,]+)/', $guard, $found)) {
                    foreach (explode(',', $found[1]) as $name) {
                        $names[$name][] = $route->uri();
                    }
                }
            }
        }
        ksort($names);

        return array_map(static fn (string $name): array => Feature::of(
            kind: 'capability',
            surface: 'super-admin',
            key: $name,
            name: 'Platform owner: ' . Feature::words($name),
            source: $names[$name][0],
            facts: ['role' => 'platform owner', 'addresses' => array_values(array_unique($names[$name]))],
        ), array_keys($names));
    }

    /** @return list<array<string, mixed>> */
    private function modules(): array
    {
        $features = [];
        foreach (json_decode($this->tree->read('modules_statuses.json'), true) as $module => $isOn) {
            $isHere = is_file($this->tree->root . '/Modules/' . $module . '/module.json');
            $features[] = Feature::of(kind: 'module', surface: 'platform', key: 'add-on ' . $module, name: 'Add-on: ' . $module, source: 'modules_statuses.json', facts: [
                'market' => Feature::PLATFORM,
                'untestable' => $isHere ? '' : 'The add-on is not in the repository',
            ]);
        }
        foreach (glob($this->tree->root . '/app/Services/*', GLOB_ONLYDIR) as $folder) {
            $name = basename($folder);
            $features[] = Feature::of(kind: 'module', surface: 'platform', key: 'service ' . $name, name: 'Module: ' . Feature::words(trim((string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $name))), source: 'app/Services/' . $name);
        }

        return $features;
    }
}
