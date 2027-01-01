<?php

namespace App\Services\Geography;

use App\Services\Staff\StaffModuleAccess;

/**
 * Who may look at the directory of places, change a place, and bring in or take back a whole country. The pages stand behind `business_settings`, which brings
 * looking with it; the other two are given by name, and neither has anything to do with who may ask a carrier for its list.
 */
final class GeographyPermissionService
{
    public const VIEW = 'geography_view';

    public const EDIT = 'geography_edit';

    public const IMPORT = 'geography_import';

    private const MODULE = 'business_settings';

    public function __construct(private readonly StaffModuleAccess $access)
    {
    }

    /** The directory belongs to no country of sale, so an employee whose countries name roles of their own needs the right in every one of them. */
    public function can(string $right): bool
    {
        return $this->access->everywhere(admin: auth('admin')->user(), permissions: [static fn (array $granted): bool => in_array($right, $granted, true) || ($right === self::VIEW && in_array(self::MODULE, $granted, true))]);
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        return [self::VIEW => 'may_look_into_the_directory_of_places', self::EDIT => 'may_change_places', self::IMPORT => 'may_bring_in_and_restore_countries'];
    }
}
