<?php

namespace Tests\Feature\Profiles;

use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\ProfileName;
use App\Models\Profile\ProfileSettingFile;
use App\Models\Profile\ProfileType;
use App\Services\Profiles\Carry\BringSettingsIn;
use App\Services\Profiles\Carry\SettingsFile;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** The settings of the profiles taken out of one shop and brought into another: seen first, agreed to, and taken back. */
class TheSettingsGoIntoAnotherShopTest extends CommissionTestCase
{
    private function publish(string $scope, int $scopeId, array $values): void
    {
        $sheets = app(ProfileSheets::class);
        $sheet = $sheets->keepDraft(sheet: $sheets->find(scope: $scope, scopeId: $scopeId), values: $values);
        $sheets->publish(sheet: $sheet, seenRevision: $sheet->revision);
    }

    private function type(string $key = 'influencer'): ProfileType
    {
        return ProfileType::query()->where('key', $key)->firstOrFail();
    }

    private function bring(string $file): TestResponse
    {
        return $this->asTheOwner()->post(route('admin.profiles.settings-file.bring-in'), ['settings_file' => UploadedFile::fake()->createWithContent('from-there.json', $file)]);
    }

    private function agree(ProfileSettingFile $file, array $ticked = []): TestResponse
    {
        return $this->asTheOwner()->post(route('admin.profiles.settings-file.agree', $file->id), $ticked + ['seen' => BringSettingsIn::seal(app(BringSettingsIn::class)->changes($file))]);
    }

    private function said(string $key, ?int $typeId = null): mixed
    {
        app(ProfileSettings::class)->forget();

        return app(ProfileSettings::class)->get($key, $typeId);
    }

    public function test_it_is_not_there_while_the_shop_has_it_off_and_only_the_main_administrator_reaches_it(): void
    {
        $this->asTheOwner()->get(route('admin.profiles.settings-file.index'))->assertNotFound();
        $this->publish('store', 0, ['carry.on' => true]);
        $this->asTheOwner()->get(route('admin.profiles.settings-file.index'))->assertOk();

        $role = DB::table('admin_roles')->insertGetId(['name' => 'Marketing', 'module_access' => json_encode(['marketing']), 'status' => 1]);
        DB::table('admins')->where('id', self::ANSWERS)->update(['admin_role_id' => $role]);
        $this->actingAs(Admin::query()->findOrFail(self::ANSWERS), 'admin')->post(route('admin.profiles.settings-file.take-out'))->assertForbidden();
    }

    public function test_a_file_shows_what_would_change_changes_it_when_agreed_and_is_taken_back(): void
    {
        $this->publish('store', 0, ['carry.on' => true, 'look.shape' => 'cut', 'directory.order' => 'most_followed', 'following.on' => true]);
        $this->publish('type', $this->type()->id, ['look.card' => 'minimal']);
        app(ProfileNames::class)->write($this->type(), 'many', 'any', 'en', 'Our people');
        $file = $this->asTheOwner()->post(route('admin.profiles.settings-file.take-out'))->assertOk()->streamedContent();

        // The other shop: what it said itself is something else.
        $this->publish('store', 0, ['carry.on' => true, 'look.shape' => 'round', 'look.align' => 'centre']);
        $this->publish('type', $this->type()->id, []);
        ProfileName::query()->delete();
        app(ProfileNames::class)->forget();

        $this->bring($file)->assertRedirect();
        $kept = ProfileSettingFile::query()->sole();
        $this->asTheOwner()->get(route('admin.profiles.settings-file.show', $kept->id))->assertOk()->assertSee('Our people')->assertSee('from-there.json');
        $this->assertSame('round', $this->said('look.shape'), 'nothing changes before somebody agrees');

        $this->agree($kept)->assertRedirect(route('admin.profiles.settings-file.index'));
        $this->assertSame(['cut', 'start', 'most_followed', 'minimal'], [$this->said('look.shape'), $this->said('look.align'), $this->said('directory.order'), $this->said('look.card', $this->type()->id)]);
        $this->assertFalse($this->said('following.on'), 'a switch stays unless it is ticked');
        $this->assertSame('Our people', app(ProfileNames::class)->of($this->type(), 'many', locale: 'en'));

        // Somebody changes one of them by hand; taking the file back leaves that alone.
        app(ProfileSheets::class)->writeBeside('store', 0, '', ['look.shape' => 'soft'], null, 'profile.settings_published');
        $this->asTheOwner()->post(route('admin.profiles.settings-file.take-back', $kept->id))->assertRedirect();
        $this->assertSame(['soft', 'centre', 'manual', 'influencer_portrait'], [$this->said('look.shape'), $this->said('look.align'), $this->said('directory.order'), $this->said('look.card', $this->type()->id)]);
        $this->assertSame(0, ProfileName::query()->count());
        $this->assertSame(2, AuditLog::query()->whereIn('action', ['profile.settings_file_agreed', 'profile.settings_file_taken_back'])->count());
    }

    public function test_what_changed_after_it_was_shown_is_shown_again_first(): void
    {
        $this->publish('store', 0, ['carry.on' => true, 'look.shape' => 'cut']);
        $file = app(SettingsFile::class)->write(withAgreements: false);
        $this->publish('store', 0, ['carry.on' => true, 'look.shape' => 'round']);
        $this->bring($file);
        $kept = ProfileSettingFile::query()->sole();
        $seen = BringSettingsIn::seal(app(BringSettingsIn::class)->changes($kept));
        $this->publish('store', 0, ['carry.on' => true, 'look.shape' => 'soft']);

        $this->asTheOwner()->post(route('admin.profiles.settings-file.agree', $kept->id), ['seen' => $seen])->assertRedirect();
        $this->assertSame('soft', $this->said('look.shape'));
        $this->assertTrue($kept->refresh()->isWaiting());
    }

    public function test_a_file_holds_no_person_and_nothing_of_it_is_believed(): void
    {
        $this->real();
        $this->publish('store', 0, ['carry.on' => true]);
        $this->publish('profile', $this->noor->id, ['look.shape' => 'cut']);
        $file = app(SettingsFile::class)->write(withAgreements: false);
        foreach (['Noor', 'Huda', '@', 'profile:', 'commission.', 'agreements'] as $never) {
            $this->assertStringNotContainsString($never, $file);
        }

        $this->bring('{"what":"something else"}')->assertRedirect();
        $this->bring('<?php echo 1;')->assertRedirect();
        $this->assertSame(0, ProfileSettingFile::query()->count());

        $was = $this->said('commission.real');
        $this->bring(json_encode(['what' => SettingsFile::WHAT, 'format' => 1, 'holds' => [
            'store' => ['look.shape' => 'cut', 'look.name_size' => 9999, 'commission.real' => null, 'commission.trial' => null, 'no.such' => 1], 'store:ZZ' => ['look.shape' => 'round'],
            'type:nobody' => ['look.shape' => 'round'], 'profile:1' => ['look.shape' => 'round'], 'words:influencer' => ['|many|any|en' => '<script>x</script>People', '|many|any|xx' => 'No'],
        ]]))->assertRedirect();
        $kept = ProfileSettingFile::query()->sole();
        $this->assertSame(['store', 'words:influencer'], array_keys($kept->content['holds']));
        $this->assertSame(['look.shape', 'look.name_size'], array_values(array_intersect(['look.shape', 'look.name_size'], array_keys($kept->content['holds']['store']))));
        $this->assertCount(7, $kept->content['left_out']);
        $this->agree($kept, ['switches' => 1])->assertRedirect();
        $this->assertSame([$was, 125], [$this->said('commission.real'), $this->said('look.name_size')]);
        $this->assertSame('xPeople', app(ProfileNames::class)->of($this->type(), 'many', locale: 'en'));
    }

    public function test_what_people_earn_goes_along_only_when_ticked_and_waits_for_a_second_person(): void
    {
        $this->real();
        $this->publish('store', 0, ['carry.on' => true]);
        $rule = ProfileCommissionRule::query()->where('scope', 'shop')->first() ?? $this->fail('the example has an agreement for everybody');
        $file = $this->asTheOwner()->post(route('admin.profiles.settings-file.take-out'), ['agreements' => 1])->assertOk()->streamedContent();
        $this->assertCount(1, json_decode($file, true)['agreements']);
        $file = str_replace('"percent": ' . json_encode($rule->percent), '"percent": 7', $file);
        $before = ProfileCommissionRule::query()->count();

        $this->bring($file);
        $this->agree(ProfileSettingFile::query()->sole());
        $this->assertSame($before, ProfileCommissionRule::query()->count(), 'not ticked, not asked for');

        $this->bring($file);
        $kept = ProfileSettingFile::query()->latest('id')->first();
        $this->asTheOwner()->get(route('admin.profiles.settings-file.show', $kept->id))->assertOk()->assertSee('7%');
        $this->agree($kept, ['agreements' => 1]);
        $asked = ProfileCommissionRule::query()->latest('id')->first();
        $this->assertSame([7.0, $rule->root_id, true], [$asked->percent, $asked->root_id, $asked->isWaiting()]);
        $this->assertTrue(ApprovalRequest::query()->where('subject_id', $asked->id)->waiting()->exists());
        $this->assertTrue(app(CommissionStage::class)->isReal(), 'what is on stays on, and a file never turns it');
    }
}
