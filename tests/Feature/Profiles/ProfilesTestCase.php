<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Security\VendorPanelTestCase;
use Tests\Support\BuildsAuditLogTable;

/** Two sellers, the shop's own store and their goods, with the tables of the public profiles as their migrations build them. */
abstract class ProfilesTestCase extends VendorPanelTestCase
{
    use BuildsAuditLogTable;

    private const TABLES = [
        'profile_change_requests', 'profile_members', 'profile_collection_products', 'profile_collections', 'profile_names', 'profile_setting_revisions', 'profile_setting_sheets', 'profile_addresses', 'profile_type_links', 'public_profiles', 'profile_types',
    ];

    private const MIGRATIONS = [
        '2027_05_01_100100_create_the_public_profiles', '2027_05_01_100200_create_the_settings_and_names_of_the_profiles', '2027_05_01_100300_create_what_a_profile_recommends',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAuditLogTable();
        $this->dropTheTablesOfTheProfiles();
        foreach (self::MIGRATIONS as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
        app(ProfileSettings::class)->forget();
    }

    protected function tearDown(): void
    {
        $this->dropTheTablesOfTheProfiles();
        app(ProfileSettings::class)->forget();
        parent::tearDown();
    }

    private function dropTheTablesOfTheProfiles(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    protected function type(string $key, bool $isActive = true): ProfileType
    {
        $type = ProfileType::query()->where('key', $key)->sole();
        $type->update(['is_active' => $isActive]);

        return $type;
    }

    /** @param array<string, mixed> $extra */
    protected function profile(string $type, array $extra = []): PublicProfile
    {
        return PublicProfile::query()->create($extra + [
            'uuid' => (string) Str::uuid(), 'type_id' => $this->type($type)->id, 'slug' => 'noor-' . Str::lower(Str::random(5)), 'name' => 'Noor', 'status' => PublicProfile::ACTIVE,
        ]);
    }

    /** @param array<string, mixed> $values */
    protected function publish(string $scope, int $scopeId, array $values): ProfileSettingSheet
    {
        $sheets = app(ProfileSheets::class);
        $sheet = $sheets->keepDraft(sheet: $sheets->find(scope: $scope, scopeId: $scopeId), values: $values);

        return $sheets->publish(sheet: $sheet, seenRevision: $sheet->revision);
    }
}
