<?php

namespace Tests\Feature\Storefront;

use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\ThemeBuilderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * F-V1: every builder mutation acts on a DRAFT, and never on a published version.
 *
 * The guard is one line -- `ThemeBuilderService::isEditable()` -- and all thirteen mutators return on it before they write. That is what
 * makes draft -> preview -> publish safe: the live storefront cannot be edited by accident, and going live is an explicit publish.
 *
 * The audit that measured this found the guard present in all thirteen and **no test anywhere calling one of them against a published
 * version**. `AdminThemeStorefrontSelectorTest` drives seven of the thirteen, but through the guard's OTHER half (a draft of another
 * market), so a change that dropped the `status === draft` comparison and kept the market one would have left every test green. This
 * class is the missing half, and it is written so that it cannot be satisfied by the market half: there is ONE theme, it is the one being
 * edited, and the only difference between the refusal and its twin is whether the version is published or a draft.
 *
 * Each of the thirteen is asserted twice: refused on the published version AND performed on the draft, because a refusal test on its own
 * cannot tell a guard from a wrong argument -- a typo'd section id would refuse just as convincingly. The row state is read back from the
 * database after every refusal, so a mutator that returned false after writing would still fail.
 *
 * The thirteen (ThemeBuilderService): addSection, updateSection, setDeliveryRules, setSectionVisibility, reorderSections,
 * duplicateSection, deleteSection, addBlock, updateBlock, setBlockVisibility, reorderBlocks, duplicateBlock, deleteBlock.
 */
class ThemeBuilderWritesOnlyToADraftTest extends TestCase
{
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private ThemeVersion $published;

    private ThemeVersion $draft;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildThemeWorld();
        $this->buildBannerTables();

        $theme = $this->giveTheme(name: 'Pharmacy', active: true);
        $this->published = $this->givePublishedVersion(theme: $theme, revision: 1, spacerHeight: 10);
        $this->draft = ThemeVersion::query()->create([
            'theme_id' => $theme->id,
            'label'    => 'Pharmacy v2',
            'status'   => ThemeVersion::STATUS_DRAFT,
            'revision' => 2,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('banners');
        Schema::dropIfExists('storages');
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_guard_answers_no_for_a_published_version_and_yes_for_a_draft(): void
    {
        $builder = app(ThemeBuilderService::class);

        self::assertFalse($builder->isEditable($this->published));
        self::assertTrue($builder->isEditable($this->draft));
    }

    /**
     * The guard asks for a draft rather than refusing a published one, which is the shape that matters: an ARCHIVED version -- a former
     * published one, restorable with one click -- is not editable either, and neither is a status nobody has invented yet.
     */
    public function test_a_version_that_is_archived_or_of_an_unknown_status_is_not_editable_either(): void
    {
        $builder = app(ThemeBuilderService::class);

        foreach ([ThemeVersion::STATUS_ARCHIVED, 'scheduled'] as $status) {
            $this->draft->status = $status;
            $this->draft->save();

            self::assertFalse($builder->isEditable($this->draft->fresh()), "a {$status} version was offered for editing");
        }
    }

    public function test_a_section_cannot_be_appended_to_a_published_page(): void
    {
        $builder = app(ThemeBuilderService::class);
        $before = $this->sectionsOf($this->published);

        self::assertNull($builder->addSection($this->published, 'home', 'spacer'));
        self::assertSame($before, $this->sectionsOf($this->published), 'a section was written into the live page');

        self::assertNotNull($builder->addSection($this->draft, 'home', 'spacer'), 'the twin: the same call on the draft');
    }

    public function test_a_published_sections_settings_are_not_rewritten(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->sectionOf($this->published);
        $drafted = $this->spacerOn($this->draft, height: 10);

        self::assertFalse($builder->updateSection($live, ['height' => 99]));
        self::assertSame(10, (int) $live->fresh()->settings['height'], 'the live spacer was resized');

        self::assertTrue($builder->updateSection($drafted, ['height' => 99]));
        self::assertSame(99, (int) $drafted->fresh()->settings['height']);
    }

    public function test_a_published_sections_delivery_rules_are_not_rewritten(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->sectionOf($this->published);
        $drafted = $this->spacerOn($this->draft, height: 10);
        $window = ['starts_at' => '2027-01-01 00:00:00', 'ends_at' => '2027-02-01 00:00:00'];

        self::assertFalse($builder->setDeliveryRules($live, $window));
        self::assertNull($live->fresh()->starts_at, 'the live section was given a schedule');
        self::assertNull($live->fresh()->ends_at);

        self::assertTrue($builder->setDeliveryRules($drafted, $window));
        self::assertNotNull($drafted->fresh()->starts_at);
    }

    public function test_a_published_section_cannot_be_hidden(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->sectionOf($this->published);
        $drafted = $this->spacerOn($this->draft, height: 10);

        self::assertFalse($builder->setSectionVisibility($live, false));
        self::assertTrue((bool) $live->fresh()->is_visible, 'the live section was hidden from the storefront');

        self::assertTrue($builder->setSectionVisibility($drafted, false));
        self::assertFalse((bool) $drafted->fresh()->is_visible);
    }

    public function test_a_published_pages_sections_cannot_be_reordered(): void
    {
        $builder = app(ThemeBuilderService::class);
        $first = $this->sectionOf($this->published);
        $second = $this->spacerOn($this->published, height: 20, sortOrder: 2);

        self::assertFalse($builder->reorderSections($this->published, 'home', [$second->id, $first->id]));
        self::assertSame([1, 2], [(int) $first->fresh()->sort_order, (int) $second->fresh()->sort_order], 'the live page was reordered');

        $draftFirst = $this->spacerOn($this->draft, height: 10, sortOrder: 1);
        $draftSecond = $this->spacerOn($this->draft, height: 20, sortOrder: 2);
        self::assertTrue($builder->reorderSections($this->draft, 'home', [$draftSecond->id, $draftFirst->id]));
        self::assertSame([2, 1], [(int) $draftFirst->fresh()->sort_order, (int) $draftSecond->fresh()->sort_order]);
    }

    public function test_a_published_section_cannot_be_duplicated(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->sectionOf($this->published);
        $before = $this->sectionsOf($this->published);

        self::assertNull($builder->duplicateSection($live));
        self::assertSame($before, $this->sectionsOf($this->published), 'a copy was written into the live page');

        self::assertNotNull($builder->duplicateSection($this->spacerOn($this->draft, height: 10)));
    }

    public function test_a_published_section_cannot_be_deleted(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->sectionOf($this->published);

        self::assertFalse($builder->deleteSection($live));
        self::assertNotNull($live->fresh(), 'the live section was deleted');

        self::assertTrue($builder->deleteSection($this->spacerOn($this->draft, height: 10)));
    }

    public function test_a_block_cannot_be_added_to_a_published_section(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->bannerSectionOn($this->published);
        $drafted = $this->bannerSectionOn($this->draft);

        self::assertNull($builder->addBlock($live, 'banner'));
        self::assertSame(0, $live->blocks()->count(), 'a block was written into the live section');

        self::assertNotNull($builder->addBlock($drafted, 'banner'), 'the twin: the same call on the draft');
    }

    public function test_a_published_blocks_settings_are_not_rewritten(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->bannerBlockOn($this->published, title: 'Live offer');
        $drafted = $this->bannerBlockOn($this->draft, title: 'Draft offer');

        self::assertFalse($builder->updateBlock($live, ['title' => 'Edited behind the publish']));
        self::assertSame('Live offer', (string) ($live->fresh()->settings['title'] ?? ''), 'the live block was edited');

        self::assertTrue($builder->updateBlock($drafted, ['title' => 'Edited on the draft']));
        self::assertSame('Edited on the draft', (string) $drafted->fresh()->settings['title']);
    }

    public function test_a_published_block_cannot_be_hidden(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->bannerBlockOn($this->published, title: 'Live offer');
        $drafted = $this->bannerBlockOn($this->draft, title: 'Draft offer');

        self::assertFalse($builder->setBlockVisibility($live, false));
        self::assertTrue((bool) $live->fresh()->is_visible, 'the live block was hidden from the storefront');

        self::assertTrue($builder->setBlockVisibility($drafted, false));
        self::assertFalse((bool) $drafted->fresh()->is_visible);
    }

    public function test_a_published_sections_blocks_cannot_be_reordered(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->bannerSectionOn($this->published);
        $first = $this->bannerBlockIn($live, title: 'First', sortOrder: 1);
        $second = $this->bannerBlockIn($live, title: 'Second', sortOrder: 2);

        self::assertFalse($builder->reorderBlocks($live, [$second->id, $first->id]));
        self::assertSame([1, 2], [(int) $first->fresh()->sort_order, (int) $second->fresh()->sort_order], 'the live blocks were reordered');

        $drafted = $this->bannerSectionOn($this->draft);
        $draftFirst = $this->bannerBlockIn($drafted, title: 'First', sortOrder: 1);
        $draftSecond = $this->bannerBlockIn($drafted, title: 'Second', sortOrder: 2);
        self::assertTrue($builder->reorderBlocks($drafted, [$draftSecond->id, $draftFirst->id]));
        self::assertSame([2, 1], [(int) $draftFirst->fresh()->sort_order, (int) $draftSecond->fresh()->sort_order]);
    }

    public function test_a_published_block_cannot_be_duplicated(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->bannerBlockOn($this->published, title: 'Live offer');

        self::assertNull($builder->duplicateBlock($live));
        self::assertSame(1, ThemeBlock::query()->where('theme_section_id', $live->theme_section_id)->count(), 'a copy was written live');

        self::assertNotNull($builder->duplicateBlock($this->bannerBlockOn($this->draft, title: 'Draft offer')));
    }

    public function test_a_published_block_cannot_be_deleted(): void
    {
        $builder = app(ThemeBuilderService::class);
        $live = $this->bannerBlockOn($this->published, title: 'Live offer');

        self::assertFalse($builder->deleteBlock($live));
        self::assertNotNull($live->fresh(), 'the live block was deleted');

        self::assertTrue($builder->deleteBlock($this->bannerBlockOn($this->draft, title: 'Draft offer')));
    }

    /**
     * The hole the audit named, pinned rather than left to be discovered: a banner-backed block of a DRAFT carries a `banner_id`, and
     * saving it pushes the edit into that banners row -- which the PUBLISHED version's block of the same banner_id draws. So an edit
     * made on a draft reaches the live page without a publish, through the banners table rather than through the builder's own guard.
     *
     * This is a characterisation test of today's behaviour, not an endorsement of it. It is for the owner to say whether a shared Banner
     * Setup row is the intent (one record, two views, as ThemeBannerLink's docblock states) or whether a draft's banner edits should be
     * held back until publish. Changing it decides which edits reach a live storefront, so it is not a coding decision.
     */
    public function test_a_draft_banner_edit_reaches_the_published_blocks_banner_row_today(): void
    {
        $bannerId = DB::table('banners')->insertGetId([
            'photo'          => 'banners/live.png',
            'url'            => 'https://lavkoo.test/live',
            'title'          => 'Live offer',
            'published'      => 1,
            'banner_type'    => 'Theme Banner',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $liveBlock = $this->bannerBlockOn($this->published, title: 'Live offer');
        $liveBlock->settings = ['title' => 'Live offer', 'banner_id' => $bannerId, 'link' => 'https://lavkoo.test/live'];
        $liveBlock->save();

        $draftBlock = $this->bannerBlockOn($this->draft, title: 'Live offer');
        $draftBlock->settings = ['title' => 'Live offer', 'banner_id' => $bannerId, 'link' => 'https://lavkoo.test/live'];
        $draftBlock->save();

        self::assertTrue(app(ThemeBuilderService::class)->updateBlock($draftBlock, [
            'title'     => 'Live offer',
            'banner_id' => $bannerId,
            'link'      => 'https://lavkoo.test/changed-on-the-draft',
        ]));

        self::assertSame(
            'https://lavkoo.test/changed-on-the-draft',
            (string) DB::table('banners')->where('id', $bannerId)->value('url'),
            'the behaviour this test characterises has changed: a draft edit no longer travels into the shared banners row',
        );
        self::assertSame(
            'https://lavkoo.test/live',
            (string) ($liveBlock->fresh()->settings['link'] ?? ''),
            'the published block itself is untouched -- what travels is the banners row it draws',
        );
    }

    /** @return array<int, array{id: int, type: string, sort_order: int, settings: ?string}> */
    private function sectionsOf(ThemeVersion $version): array
    {
        return DB::table('theme_sections')->where('theme_version_id', $version->id)
            ->orderBy('id')->get(['id', 'type', 'sort_order', 'settings'])
            ->map(fn ($row): array => (array) $row)->all();
    }

    private function sectionOf(ThemeVersion $version): ThemeSection
    {
        return ThemeSection::query()->where('theme_version_id', $version->id)->orderBy('id')->firstOrFail();
    }

    private function spacerOn(ThemeVersion $version, int $height, int $sortOrder = 1): ThemeSection
    {
        return ThemeSection::query()->create([
            'theme_version_id' => $version->id,
            'page'             => 'home',
            'type'             => 'spacer',
            'sort_order'       => $sortOrder,
            'is_visible'       => true,
            'settings'         => ['height' => $height],
        ]);
    }

    private function bannerSectionOn(ThemeVersion $version): ThemeSection
    {
        return ThemeSection::query()->create([
            'theme_version_id' => $version->id,
            'page'             => 'home',
            'type'             => 'promotional_banner',
            'sort_order'       => 5,
            'is_visible'       => true,
            'settings'         => ['style' => 'tiles', 'columns' => 2],
        ]);
    }

    private function bannerBlockOn(ThemeVersion $version, string $title): ThemeBlock
    {
        return $this->bannerBlockIn($this->bannerSectionOn($version), title: $title);
    }

    private function bannerBlockIn(ThemeSection $section, string $title, int $sortOrder = 1): ThemeBlock
    {
        return ThemeBlock::query()->create([
            'theme_section_id' => $section->id,
            'type'             => 'banner',
            'sort_order'       => $sortOrder,
            'is_visible'       => true,
            'settings'         => ['title' => $title],
        ]);
    }

    /**
     * The shared Banner Setup table the smart link writes through, and the `storages` row the Banner model's own `saved` hook writes --
     * built rather than left out, because left out it makes every write throw inside the hook, after the insert.
     */
    private function buildBannerTables(): void
    {
        Schema::dropIfExists('banners');
        Schema::create('banners', static function (Blueprint $table): void {
            $table->id();
            $table->string('photo')->nullable();
            $table->string('banner_type')->nullable();
            $table->string('theme')->nullable();
            $table->boolean('published')->default(true);
            $table->integer('priority')->default(0);
            $table->string('url')->nullable();
            $table->string('resource_type')->nullable();
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('title')->nullable();
            $table->string('sub_title')->nullable();
            $table->string('button_text')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('storages');
        Schema::create('storages', static function (Blueprint $table): void {
            $table->id();
            $table->string('data_type')->nullable();
            $table->unsignedBigInteger('data_id')->nullable();
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });
    }
}
