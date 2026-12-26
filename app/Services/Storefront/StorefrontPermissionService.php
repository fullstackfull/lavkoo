<?php

namespace App\Services\Storefront;

use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffModuleAccess;
use App\Utils\Helpers;

/**
 * Who may take the steps of a storefront in the admin panel (I2-03, I2-11).
 *
 * It layers on the panel's role-based access exactly the way MonitoringPermissionService does: the keys are read from the `module_access` of the admin's role, the master
 * admin (the first role) holds all of them, and no existing role holds any until someone grants it in the role form. The legal texts are split in two so that a person who
 * writes a text cannot also approve and publish it: the service refuses the author as the approver, and the role refuses it before the request reaches the service.
 *
 * A step is about ONE storefront, so an employee whose countries name roles of their own (g:254) takes it with the role of that country: {@see canFor()}. Moving the default
 * storefront is about none of them and needs the permission in every country they hold.
 */
final class StorefrontPermissionService
{
    /** Marks a storefront ready, activates it, pauses it in a mode and resumes it. */
    public const LIFECYCLE = 'storefront_lifecycle';

    /** Writes the legal texts of a storefront: a draft from a template, an edit, a new version, and putting a draft away. */
    public const LEGAL_WRITE = 'storefront_legal_write';

    /** Approves a legal text written by someone else, publishes it from a day, and revokes it. */
    public const LEGAL_APPROVE = 'storefront_legal_approve';

    /**
     * Moves the platform's DEFAULT storefront, and withdraws the record so the configured one is the default again (I2-17, A1-03).
     *
     * Its own permission rather than the lifecycle's, because the act is of a different size: pausing a market stops that market, while
     * moving the default changes which market every visitor who names none is served -- the platform's front door. A role that may stop
     * Kuwait is not thereby a role that may point the whole platform at it.
     */
    public const DEFAULT_STOREFRONT = 'storefront_default';

    /**
     * @return array<string, string> the permissions a role may hold, each with the translation key of its label in the role form
     */
    public static function all(): array
    {
        return [
            self::LIFECYCLE => 'storefront_permission_lifecycle',
            self::LEGAL_WRITE => 'storefront_permission_legal_write',
            self::LEGAL_APPROVE => 'storefront_permission_legal_approve',
            self::DEFAULT_STOREFRONT => 'storefront_permission_default',
        ];
    }

    /** Whether the signed-in admin holds a permission for at least one storefront, which is what a menu and the list of storefronts ask. */
    public static function can(string $permission): bool
    {
        return $permission === self::DEFAULT_STOREFRONT
            ? self::canFor(permission: $permission, country: null)
            : Helpers::module_permission_check(mod_name: $permission);
    }

    /** Whether the signed-in admin holds a permission for one storefront; for one nobody can name (null) they need it in every country they hold. */
    public static function canFor(string $permission, ?string $country): bool
    {
        return app(StaffModuleAccess::class)->inCountry(
            admin: auth('admin')->user(),
            country: $country === null || $permission === self::DEFAULT_STOREFRONT ? null : strtoupper($country),
            permissions: [$permission],
        );
    }

    /** Whether the signed-in admin may add a market: it is a new one for the whole platform, so an employee who works with some countries only does not. */
    public static function canAddAMarket(): bool
    {
        return self::can(permission: self::LIFECYCLE) && app(StaffCountryScope::class)->countriesHeldBy(admin: auth('admin')->user()) === null;
    }

    /** Whether the signed-in admin may open the storefront screens at all: any one of the permissions is enough to read them. */
    public static function canOpenTheScreens(): bool
    {
        return collect(array_keys(self::all()))->contains(static fn (string $permission): bool => self::can(permission: $permission));
    }

    /** Whether the signed-in admin may read about one storefront: any one of the permissions there is enough. */
    public static function canRead(string $country): bool
    {
        return collect(array_keys(self::all()))->contains(static fn (string $permission): bool => self::canFor(permission: $permission, country: $country));
    }
}
