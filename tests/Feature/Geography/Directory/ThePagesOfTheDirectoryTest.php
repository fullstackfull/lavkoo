<?php

namespace Tests\Feature\Geography\Directory;

use App\Models\BusinessSetting;
use App\Services\Geography\Directory\DirectorySchema;
use App\Services\Geography\Editing\PlaceEditor;
use App\Services\Geography\GeographyPermissionService;
use App\Services\Geography\GeographySwitch;
use App\Services\Geography\Works\DirectoryWorks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Address\AdminAddressTestCase;
use Tests\Support\InventsAWorld;
use Tests\Support\WritesPackagesOfPlaces;

/** The two pages of the directory in the panel: who sees them, what they show, and that each change a person makes there arrives. */
class ThePagesOfTheDirectoryTest extends AdminAddressTestCase
{
    use InventsAWorld;
    use WritesPackagesOfPlaces;

    private const EDITOR = 11;

    private const IMPORTER = 12;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inventAWorld();
        $this->folder();
        $this->employee(self::EDITOR, [GeographyPermissionService::VIEW, GeographyPermissionService::EDIT]);
        $this->employee(self::IMPORTER, [GeographyPermissionService::VIEW, GeographyPermissionService::IMPORT]);
        $this->switchTo(true);
    }

    public function test_with_the_switch_off_no_page_is_there_and_nothing_is_written(): void
    {
        $this->switchTo(false);
        foreach (['directory.index', 'directory.find', 'import.index', 'import.template'] as $page) {
            $this->signIn()->get(route("admin.geography.{$page}"))->assertNotFound();
        }
        $this->signIn()->post(route('admin.geography.import.ask'), ['what' => 'world'])->assertNotFound();
        $this->signIn()->post($this->change('village'), ['change' => 'rename', 'name' => 'Other'])->assertNotFound();
        $this->assertSame(0, DB::table('geo_works')->count());
        $this->assertSame('Umm Ramla', $this->stored('village')->name);
    }

    public function test_each_right_opens_its_own_part(): void
    {
        $this->signIn(2)->get(route('admin.geography.directory.index'))->assertForbidden();
        foreach ([self::BUSINESS_SETTINGS_ADMIN, self::EDITOR, self::IMPORTER] as $admin) {
            $this->signIn($admin)->get(route('admin.geography.directory.index'))->assertOk();
            $this->signIn($admin)->get(route('admin.geography.import.index'))->assertOk();
        }

        $rename = ['change' => 'rename', 'name' => 'Umm Ramla the Second'];
        $this->signIn(self::BUSINESS_SETTINGS_ADMIN)->post($this->change('village'), $rename)->assertForbidden();
        $this->signIn(self::IMPORTER)->post($this->change('village'), $rename)->assertForbidden();
        $this->signIn(self::EDITOR)->post(route('admin.geography.import.ask'), ['what' => 'world'])->assertForbidden();
        $this->signIn(self::EDITOR)->post(route('admin.geography.import.levels', 'XA'), [])->assertForbidden();
        $this->assertSame(0, DB::table('geo_works')->count());

        $this->signIn(self::EDITOR)->post($this->change('village'), $rename)->assertRedirect();
        $this->assertSame('Umm Ramla the Second', $this->stored('village')->name);
        $this->signIn(self::IMPORTER)->post(route('admin.geography.import.ask'), ['what' => 'world'])->assertRedirect();
        $this->assertSame(1, DB::table('geo_works')->count());
    }

    public function test_a_person_walks_down_and_finds_by_any_name(): void
    {
        $this->signIn()->get(route('admin.geography.directory.index', ['country' => 'XA']))->assertOk()->assertSee('North Governorate')->assertDontSee('Umm Ramla');
        $this->get(route('admin.geography.directory.index', ['country' => 'XA', 'under' => $this->places['south']]))->assertOk()->assertSee('Umm Ramla')->assertDontSee('Doubtful');
        $this->get(route('admin.geography.directory.index', ['country' => 'XA', 'q' => 'ام رمله']))->assertOk()->assertSee('Umm Ramla');
        $this->get(route('admin.geography.directory.index', ['country' => 'XA', 'q' => 'nowhere at all']))->assertOk()->assertSee(translate('no_place_of_this_name'));
        $found = $this->getJson(route('admin.geography.directory.find', ['country' => 'XA', 'q' => 'harbour']))->assertOk()->json();
        $this->assertEqualsCanonicalizing([$this->places['harbour-north'], $this->places['harbour-south'], $this->places['old-harbour']], array_column($found, 'id'));
    }

    public function test_every_kind_of_place_has_its_page(): void
    {
        foreach (['XA', 'north', 'capital', 'village', 'ruin', 'merged', 'held', 'zeros'] as $called) {
            $this->signIn()->get(route('admin.geography.directory.place', $this->places[$called]))->assertOk();
        }
        $this->get(route('admin.geography.directory.place', 999999))->assertNotFound();
    }

    public function test_every_change_of_a_place_arrives_and_is_told(): void
    {
        $seen = fn (string $called): string => app(PlaceEditor::class)->effect($this->places[$called])->mark();
        $this->signIn();
        $this->post($this->change('village'), ['change' => 'add_name', 'name' => 'Ramla Town', 'language' => 'en', 'kind' => 'common'])->assertSessionHasNoErrors();
        $this->post($this->change('village'), ['change' => 'point', 'latitude' => '12.5', 'longitude' => '-3'])->assertSessionHasNoErrors();
        $this->post($this->change('village'), ['change' => 'confirm'])->assertSessionHasNoErrors();
        $this->post($this->change('village'), ['change' => 'level', 'level' => 'district', 'selectable' => '0'])->assertSessionHasNoErrors();
        $this->post($this->change('village'), ['change' => 'move', 'to' => $this->places['harbour-south'], 'reason' => 'It grew', 'seen' => $seen('village')])->assertSessionHasNoErrors();
        $this->post($this->change('old-harbour'), ['change' => 'merge', 'to' => $this->places['harbour-south'], 'reason' => 'The same town', 'seen' => $seen('old-harbour')])
            ->assertRedirect(route('admin.geography.directory.place', $this->places['harbour-south']));
        $this->post($this->change('capital'), ['change' => 'split', 'name' => 'New Madar', 'along' => [$this->places['district-two']], 'reason' => 'It was divided', 'seen' => $seen('capital')])->assertSessionHasNoErrors();
        $this->post($this->change('harbour-north'), ['change' => 'put_away', 'as' => 'held', 'reason' => 'Not certain', 'seen' => $seen('harbour-north')])->assertSessionHasNoErrors();
        $this->post($this->change('held'), ['change' => 'bring_back'])->assertSessionHasNoErrors();

        $village = $this->stored('village');
        $this->assertSame(['district', $this->places['harbour-south'], 1], [$village->level, (int) $village->parent_id, (int) $village->checked]);
        $this->assertEquals(12.5, $village->latitude);
        $this->assertSame(['merged', 'held', 'active'], [$this->stored('old-harbour')->status, $this->stored('harbour-north')->status, $this->stored('held')->status]);
        $this->assertSame((int) DB::table('geo_places')->where('name', 'New Madar')->value('id'), (int) $this->stored('district-two')->parent_id);
        $this->get(route('admin.geography.directory.place', $this->places['village']))->assertOk()->assertSee('It grew')->assertSee(translate('place_change_moved'));
    }

    public function test_a_change_that_others_feel_asks_for_a_reason_and_for_eyes_on_the_effect(): void
    {
        $this->signIn();
        $this->post($this->change('village'), ['change' => 'put_away', 'as' => 'held', 'seen' => 'x'])->assertSessionHasErrors('reason');
        $this->post($this->change('capital'), ['change' => 'put_away', 'as' => 'held', 'reason' => 'So', 'seen' => 'something older'])->assertRedirect();
        $this->assertContains(translate('look_at_what_hangs_on_this_place_first'), $this->toasts());
        $this->post($this->change('village'), ['change' => 'drop everything'])->assertSessionHasErrors('change');
        $this->assertSame('active', $this->stored('capital')->status);
    }

    public function test_a_place_is_added_where_the_person_stands(): void
    {
        $this->signIn()->post(route('admin.geography.directory.add'), ['country' => 'XA', 'under' => $this->places['south'], 'level' => 'locality', 'name' => 'Fresh Village', 'name_ar' => 'القرية الجديدة'])->assertSessionHasNoErrors();
        $this->assertSame($this->places['south'], (int) DB::table('geo_places')->where('name', 'Fresh Village')->value('parent_id'));
    }

    public function test_the_world_is_asked_for_and_nothing_is_fetched_while_the_page_waits(): void
    {
        $this->signIn()->post(route('admin.geography.import.ask'), ['what' => 'world'])->assertRedirect(route('admin.geography.import.index'));
        $this->post(route('admin.geography.import.ask'), ['what' => 'world']);
        $this->post(route('admin.geography.import.ask'), ['what' => 'country', 'country' => 'XB']);
        $this->assertSame(['world', 'country'], DB::table('geo_works')->orderBy('id')->pluck('kind')->all());
        Http::assertNothingSent();

        $workId = (int) DB::table('geo_works')->min('id');
        $this->get(route('admin.geography.import.index'))->assertOk()->assertSee(translate('directory_state_waiting'));
        $this->post(route('admin.geography.import.decide', $workId), ['decision' => 'stop']);
        $this->assertSame('stopped', DB::table('geo_works')->where('id', $workId)->value('state'));
        $this->post(route('admin.geography.import.decide', $workId), ['decision' => 'approve']);
        $this->assertSame('stopped', DB::table('geo_works')->where('id', $workId)->value('state'), 'What was not looked at is not approved.');
    }

    public function test_a_file_goes_from_the_form_to_the_places_and_back(): void
    {
        $file = UploadedFile::fake()->createWithContent('villages.csv', "Name,الاسم العربي,Governorate\nHill Village,قرية التل,South Governorate\nSea Village,قرية البحر,South Governorate\n=HYPERLINK(1),,Nowhere\n");
        $answer = $this->signIn(self::IMPORTER)->post(route('admin.geography.import.upload'), ['file' => $file, 'country' => 'XA', 'level' => 'locality']);
        $columns = $answer->assertRedirect()->headers->get('Location');
        $this->get($columns)->assertOk()->assertSee('Hill Village')->assertSee('قرية التل')->assertSee(translate('column_name_ar'));

        $mark = basename((string) parse_url($columns, PHP_URL_PATH));
        $this->post(route('admin.geography.import.read', $mark), ['country' => 'XA', 'level' => 'locality', 'source' => 'Ministry list', 'licence' => 'Open', 'map' => ['name' => 'Name', 'name_ar' => 'الاسم العربي', 'region' => 'Governorate']])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.geography.import.index'));
        app(DirectoryWorks::class)->goOn();
        $work = DB::table('geo_works')->first();
        $this->assertSame('looked', $work->state, (string) $work->problem);
        $this->assertSame(0, DB::table('geo_places')->where('name', 'Hill Village')->count());
        $this->get(route('admin.geography.import.index'))->assertOk()->assertSee(translate('publish_it'));

        $this->post(route('admin.geography.import.decide', $work->id), ['decision' => 'approve'])->assertRedirect();
        app(DirectoryWorks::class)->goOn();
        $this->assertSame($this->places['south'], (int) DB::table('geo_places')->where('name', 'Hill Village')->value('parent_id'));
        $page = $this->get(route('admin.geography.import.country', 'XA'))->assertOk()->assertSee('Ministry list')->assertSee(translate('go_back_to_the_release_before'));
        $page->assertSee(translate('what_was_set_apart'));

        $this->post(route('admin.geography.import.restore', 'XA'), ['source' => DB::table('geo_releases')->where('kind', 'file')->value('source_code')])->assertRedirect();
        app(DirectoryWorks::class)->goOn();
        $this->assertNotSame('active', DB::table('geo_places')->where('name', 'Hill Village')->value('status'));
    }

    public function test_two_releases_are_laid_side_by_side(): void
    {
        $rows = [['r' => '1', 'l' => 'country', 'n' => 'Xylo', 'c' => 1], ['r' => '20', 'u' => '1', 'l' => 'locality', 'n' => 'First Town'], ['r' => '21', 'u' => '1', 'l' => 'locality', 'n' => 'Gone Town']];
        $this->install($this->package('one', ['XC' => $rows]));
        $this->travel(1)->minutes();
        $this->install($this->package('two', ['XC' => [$rows[0], $rows[1], ['r' => '22', 'u' => '1', 'l' => 'locality', 'n' => 'Came Town']]]), isApproved: true);
        $releases = DB::table('geo_release_countries')->where('country_code', 'XC')->orderBy('id')->pluck('release_id');
        $this->signIn()->get(route('admin.geography.import.compare', ['country' => 'XC', 'first' => $releases[0], 'second' => $releases[1]]))->assertOk()->assertSee('Came Town')->assertSee('Gone Town')->assertDontSee('First Town');
    }

    public function test_the_levels_of_a_country_are_named_and_taken_back(): void
    {
        $this->signIn()->post(route('admin.geography.import.levels', 'XA'), ['levels' => [
            'admin1' => ['ar' => 'ولاية', 'en' => 'State', 'use' => 'required'], 'locality' => ['ar' => 'بلدة', 'en' => 'Town', 'use' => 'required', 'chosen' => '1'], 'district' => ['ar' => 'حارة', 'en' => 'Lane', 'use' => 'hidden'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [(int) $this->stored('village')->is_selectable, (int) $this->stored('district-one')->is_selectable]);
        $this->get(route('admin.geography.import.country', 'XA'))->assertOk()->assertSee('State');
        $this->post(route('admin.geography.import.levels.forget', 'XA'))->assertRedirect();
        $this->get(route('admin.geography.import.country', 'XA'))->assertOk()->assertDontSee('>State<', false);
        $this->assertContains('geography.template_written', $this->auditActions());
    }

    public function test_an_empty_directory_says_what_to_do_first(): void
    {
        foreach (['geo_countries', 'geo_place_names', 'geo_place_keys', 'geo_places'] as $table) {
            DB::table($table)->delete();
        }
        $this->signIn()->get(route('admin.geography.directory.index'))->assertOk()->assertSee(translate('the_directory_is_empty'));
        $this->get(route('admin.geography.import.index'))->assertOk()->assertSee(translate('bring_the_world_in'));
    }

    public function test_the_empty_table_has_the_heads_the_page_knows(): void
    {
        $this->assertStringContainsString('"name_ar"', $this->signIn()->get(route('admin.geography.import.template'))->assertOk()->getContent());
    }

    private function change(string $called): string
    {
        return route('admin.geography.directory.change', $this->places[$called]);
    }

    private function stored(string $called): object
    {
        return DB::table('geo_places')->where('id', $this->places[$called])->first();
    }

    /** @param list<string> $rights */
    private function employee(int $id, array $rights): void
    {
        DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role {$id}", 'module_access' => json_encode($rights), 'status' => 1]);
        DB::table('admins')->insert(['id' => $id, 'name' => "Employee {$id}", 'email' => "employee{$id}@example.test", 'admin_role_id' => $id]);
    }

    private function switchTo(bool $isOn): void
    {
        BusinessSetting::query()->updateOrInsert(['type' => GeographySwitch::SETTING], ['value' => $isOn ? '1' : '0']);
        Cache::flush();
        DirectorySchema::forget();
    }
}
