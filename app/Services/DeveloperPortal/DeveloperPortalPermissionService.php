<?php

namespace App\Services\DeveloperPortal;

use App\Services\Staff\StaffModuleAccess;

/**
 * Reading the API documentation and firing requests at the platform are not the same permission.
 *
 * Analytics and monitoring were each split into capabilities because they expose more than an
 * ordinary screen. The Developer Portal was not: holding the coarse `system_settings` module opened
 * all of it, including the console — which issues real, authenticated requests against this
 * installation. Anyone who could read the docs could also call the endpoints they describe.
 *
 * So three capabilities, in order of what they let somebody do:
 *
 *   VIEW      read the endpoint catalogue, the schemas and the exports. Harmless, and implied by
 *             the module so every role that has the portal today keeps the pages it reads.
 *   CONSOLE   execute a request from the page. Never implied — it is the one capability that acts
 *             on the platform rather than describing it, and the whole reason for this split.
 *   SNAPSHOT  capture an API surface snapshot, which writes a stored baseline that later runs are
 *             compared against. A write, so it is granted rather than inherited.
 *
 * The narrowing is deliberate and it is the point: a role that could use the console yesterday and
 * holds only the module needs the console capability granted to keep it. Master admin is unchanged.
 */
class DeveloperPortalPermissionService
{
    public const VIEW     = 'developer_view';
    public const CONSOLE  = 'developer_console';
    public const SNAPSHOT = 'developer_snapshot';

    /** The coarse module that already gates the developer routes. */
    private const MODULE = 'system_settings';

    /**
     * What the module grant carries on its own.
     *
     * Reading only. Both of the others do something, and something is what has to be asked for.
     *
     * @var array<int, string>
     */
    private const IMPLIED_BY_MODULE = [self::VIEW];

    /** @var array<string, string> dotted spelling => canonical key */
    private const ALIASES = [
        'developer.view' => self::VIEW,
        'developer.console' => self::CONSOLE,
        'developer.snapshot' => self::SNAPSHOT,
    ];

    public function __construct(private readonly StaffModuleAccess $access)
    {
    }

    /**
     * The master admin (role 1) keeps full access, consistent with the rest of the panel. The API
     * belongs to no country, so an employee whose countries name roles of their own (g:254) needs
     * the capability in every one of them.
     */
    public function can(string $capability): bool
    {
        return $this->access->everywhere(
            admin: auth('admin')->user(),
            permissions: [static fn (array $granted): bool => self::roleHolds(capability: $capability, granted: $granted)],
        );
    }

    public function canView(): bool
    {
        return $this->can(self::VIEW);
    }

    public function canUseConsole(): bool
    {
        return $this->can(self::CONSOLE);
    }

    public function canSnapshot(): bool
    {
        return $this->can(self::SNAPSHOT);
    }

    /**
     * Every capability, for the role editor.
     *
     * @return array<string, string> key => translation key for its label
     */
    public static function all(): array
    {
        return [
            self::VIEW => 'developer_read_the_api_documentation',
            self::CONSOLE => 'developer_send_requests_from_the_api_console',
            self::SNAPSHOT => 'developer_capture_an_api_surface_snapshot',
        ];
    }

    /**
     * Whether one role holds a capability: by its name in either spelling, or through the module.
     *
     * @param list<string> $granted
     */
    private static function roleHolds(string $capability, array $granted): bool
    {
        $keys = array_map(static fn (string $entry): string => self::ALIASES[$entry] ?? $entry, $granted);

        return in_array($capability, $keys, true)
            || (in_array(self::MODULE, $keys, true) && in_array($capability, self::IMPLIED_BY_MODULE, true));
    }
}
