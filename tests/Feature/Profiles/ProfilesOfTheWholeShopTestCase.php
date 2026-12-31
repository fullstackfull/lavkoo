<?php

namespace Tests\Feature\Profiles;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use App\Services\Profiles\ProfileWriter;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** A shop in which every page opens, with nobody in its profiles and everything of them off. */
abstract class ProfilesOfTheWholeShopTestCase extends TestCase
{
    use OpensTheWholeShop;

    private const HELD = ['profile_applications', 'profile_statements', 'profile_ledger_entries', 'profile_commission_movements', 'profile_commission_lines', 'profile_commission_rules', 'profile_order_credits', 'profile_coupons', 'profile_links', 'profile_change_requests', 'profile_followers', 'profile_letters', 'profile_members', 'profile_collection_products', 'profile_collections', 'profile_names', 'profile_setting_files', 'profile_setting_revisions', 'profile_setting_sheets', 'profile_addresses', 'profile_type_links', 'public_profiles'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        foreach (self::HELD as $table) {
            DB::table($table)->delete();
        }
        app(ProfileSettings::class)->forget();
        app(ProfileNames::class)->forget();
    }

    protected function tearDown(): void
    {
        app(ProfileSettings::class)->forget();
        app(ProfileNames::class)->forget();
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    protected function typeCalled(string $key): ProfileType
    {
        return ProfileType::query()->where('key', $key)->sole();
    }

    /** @param array<string, mixed> $values */
    protected function published(string $type, array $values): PublicProfile
    {
        $this->typeCalled($type)->update(['is_active' => true]);
        $writer = app(ProfileWriter::class);

        return $writer->setStatus($writer->create(type: $this->typeCalled($type), values: $values), PublicProfile::ACTIVE);
    }

    /** @param array<string, mixed> $more */
    protected function turnOn(array $more = []): void
    {
        $sheets = app(ProfileSheets::class);
        $sheet = $sheets->keepDraft($sheets->find('store'), $more + ['system.on' => true, 'system.web' => true]);
        $sheets->publish(sheet: $sheet, seenRevision: (int) $sheet->revision);
        $this->app->forgetScopedInstances();
    }

    protected function asTheOwner(): static
    {
        return $this->withoutMiddleware(VerifyCsrfToken::class)->actingAs(Admin::query()->findOrFail(1), 'admin');
    }
}
