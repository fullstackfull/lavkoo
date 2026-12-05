<?php

namespace Tests\Feature\Localization;

use Illuminate\Support\Facades\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Tests\Support\LanguageFiles;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The mechanism that keeps a test run out of `resources/lang` (M2), from the inside.
 *
 * {@see \Tests\Unit\Ci\CiLanguageFilesStayUnchangedTest} proves the CI gate and the switch that names an offending test. This proves the
 * two properties of the restore itself that a gate cannot see, each of which was once a defect:
 *
 *   - **every locale, not the three a test was once seen to dirty.** A refusal rendered with `lang: ks` rewrites that locale's file, and
 *     a trait that remembered `en`, `sa` and `ae` left it in the tree (found by Reviewer B). The parameters below are every locale the
 *     repository tracks a file for;
 *   - **the copy is the PRISTINE one the process read first, never whatever the test before left.** The old copy was taken afresh in each
 *     test's `setUp`, so a key written by a test with no restore of its own was adopted as the baseline by the next test that had one, and
 *     put back by it -- a dirty tree that every later restore then preserved.
 *
 * `translate()` itself is unchanged and is meant to be: it still appends the key, which is what the assertions here read. What changed is
 * that the file is put back afterwards.
 */
class ATestRunLeavesTheLanguageFilesAloneTest extends TestCase
{
    /** @return array<string, array{0: string}> every locale the repository tracks a new-messages file for */
    public static function everyTrackedLocale(): array
    {
        return ['ae' => ['ae'], 'bd' => ['bd'], 'en' => ['en'], 'es' => ['es'], 'in' => ['in'], 'ks' => ['ks'], 'sa' => ['sa']];
    }

    private function aKeyNoLocaleHolds(): string
    {
        return 'zz_language_restore_' . getmypid() . '_' . $this->name();
    }

    private function path(string $locale): string
    {
        return base_path("resources/lang/{$locale}/new-messages.php");
    }

    #[DataProvider('everyTrackedLocale')]
    public function test_a_key_written_in_any_locale_is_named_and_put_back(string $locale): void
    {
        $key = $this->aKeyNoLocaleHolds();
        $before = (string) file_get_contents($this->path($locale));
        Session::put('local', $locale);

        translate($key);

        $this->assertStringContainsString($key, (string) file_get_contents($this->path($locale)), 'translate() still appends the key');
        $this->assertSame(
            [$this->path($locale) => [$key]],
            $this->keysWrittenToTheLanguageFiles(),
            'the write is named, with the file and the key, which is what the switch reports and the gate cannot',
        );

        $this->restoreLanguageFiles();

        $this->assertSame($before, (string) file_get_contents($this->path($locale)), "{$locale} is put back exactly as it was");
        $this->assertSame([], $this->keysWrittenToTheLanguageFiles(), 'and nothing is left to report');
    }

    public function test_a_write_in_two_locales_at_once_is_put_back_in_both(): void
    {
        $key = $this->aKeyNoLocaleHolds();
        $before = ['bd' => (string) file_get_contents($this->path('bd')), 'in' => (string) file_get_contents($this->path('in'))];

        foreach (['bd', 'in'] as $locale) {
            Session::put('local', $locale);
            translate($key);
        }

        $this->assertSame([$this->path('bd'), $this->path('in')], array_keys($this->keysWrittenToTheLanguageFiles()));

        $this->restoreLanguageFiles();

        foreach ($before as $locale => $contents) {
            $this->assertSame($contents, (string) file_get_contents($this->path($locale)));
        }
    }

    /**
     * The copy is the one this process read first. A file already holding a key -- a test before this one wrote it and did not put it
     * back -- is not adopted as the baseline, so one unguarded test cannot make every restore after it preserve its key.
     */
    public function test_a_dirty_file_is_never_adopted_as_the_copy_to_put_back(): void
    {
        $path = $this->path('in');
        $before = (string) file_get_contents($path);
        $key = $this->aKeyNoLocaleHolds();

        file_put_contents($path, substr($before, 0, -3) . "\t'{$key}' => 'Written by hand',\n];\n");
        $this->rememberLanguageFiles();

        $this->assertSame([$path => [$key]], $this->keysWrittenToTheLanguageFiles(), 'remembering again does not re-read the file');

        $this->restoreLanguageFiles();

        $this->assertSame($before, (string) file_get_contents($path));
    }

    /** The cheap path: a run that wrote nothing reads none of the 3.8MB, which is why this may sit in the base class at all. */
    public function test_a_file_nothing_wrote_to_is_reported_without_being_read(): void
    {
        $this->assertSame([], $this->keysWrittenToTheLanguageFiles());
    }

    /**
     * The copy is held ONCE for the process, which is why it may be held at all.
     *
     * A trait's static property belongs to the class that USES the trait, not to the trait -- measured on PHP 8.3, a parent and a child
     * that both `use` it each get their own. 196 classes use this one and the seven files are 3.8MB, so a copy per class would hold three
     * quarters of a gigabyte for the length of a run, where the per-instance copy it replaced was freed after each test. So the state
     * lives in one class and the trait holds none, and this is the assertion that stops it moving back.
     */
    public function test_the_trait_holds_no_state_of_its_own(): void
    {
        $this->assertSame(
            [],
            array_map(
                static fn (ReflectionProperty $property): string => $property->getName(),
                (new ReflectionClass(RestoresLanguageFiles::class))->getProperties(),
            ),
            'a property declared here is one copy per using class, and there are 196 of them',
        );

        $held = (new ReflectionProperty(LanguageFiles::class, 'copies'))->getValue();

        $this->assertCount(7, (array) $held, 'one copy of each tracked locale, for the whole process');
    }

    /**
     * A file that moved without GAINING a key never blames a test.
     *
     * This is half of what two runs in one working tree did on 2026-12-05: the other run's restore put a file back while this one was
     * between two tests, so the file was not byte for byte the copy, and the guard failed a test for "write 0 key(s)" and then named
     * none. The restore still has to put such a file back, so the two questions are now asked separately.
     */
    public function test_a_file_that_moved_without_gaining_a_key_is_restored_and_blames_nobody(): void
    {
        $path = $this->path('en');
        $before = (string) file_get_contents($path);
        file_put_contents($path, str_replace("<?php\n", "<?php\n\n// another run rewrote this file\n", $before));

        $this->assertSame([], $this->keysWrittenToTheLanguageFiles(), 'no key was invented, so no test may be failed for it');
        $this->assertSame([$path => []], LanguageFiles::filesThatMoved(), 'and the restore is still told to put it back');

        $this->restoreLanguageFiles();

        $this->assertSame($before, (string) file_get_contents($path));
    }

    /**
     * The other half: with the naming switch on, a second live run in the same tree is refused rather than described, because neither run
     * can tell whose key it is reading. Once, so the refusal cannot drown the run it stops.
     */
    public function test_a_second_live_run_in_the_same_tree_is_refused_once_and_names_it(): void
    {
        $announcement = $this->announceAForeignRun(pid: 1);
        config(['gcc.tests.language_file_writes_are_failures' => true]);

        try {
            $this->assertContains(1, LanguageFiles::otherLiveRuns(), 'the other run is seen');

            $refuse = (new ReflectionMethod(TestCase::class, 'refuseToNameAnOffendingTestWhileAnotherRunSharesTheTree'));

            try {
                $refuse->invoke($this);
                $this->fail('a shared working tree must stop the run that would misname a test');
            } catch (RuntimeException $refusal) {
                $this->assertStringContainsString('pid 1', $refusal->getMessage());
                $this->assertStringContainsString(base_path(), $refusal->getMessage());
            }

            $refuse->invoke($this);
        } finally {
            (new ReflectionProperty(TestCase::class, 'sharedTreeWasRefused'))->setValue(null, false);
            @unlink($announcement);
        }
    }

    /** Announces a run of another process in this working tree, the way a real run announces itself. */
    private function announceAForeignRun(int $pid): string
    {
        $this->assertTrue(is_dir('/proc/' . $pid), 'the stand-in has to be a process that is really live');

        $directory = (string) (new ReflectionMethod(LanguageFiles::class, 'liveRunsDirectory'))->invoke(null);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($announcement = $directory . '/' . $pid, base_path());

        return $announcement;
    }
}
