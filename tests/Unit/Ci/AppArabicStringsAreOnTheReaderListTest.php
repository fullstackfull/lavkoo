<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The Arabic the two Flutter apps put in front of people is on the native reader's list, and the tool that put it there works (M1-13).
 *
 * The list covered `resources/lang` of the server and nothing else, while the review register named the apps' translation files and then
 * said, in its own known gaps, that their text "has to be read there" -- which means read by nobody. Forty-three seller strings and four
 * customer strings were named in the guide and listed in no document a reviewer opens.
 *
 * `docs/gcc/tools/list_arabic_strings.py --apps` now reads every remote branch of each app except `main` and lists what it adds to
 * `assets/language`, once, under the first branch that adds it. Every branch, not a named one: a string on a branch nobody mentioned would
 * otherwise be reviewed by nobody, which is the failure this is about.
 *
 * Two things are checked, and they are different questions.
 *
 *  - **The list**, which is in this repository: it has a section per app, every row of it names a file, a key and text that really contains
 *    Arabic, and it still says that nothing on it has been read and that the outcome belongs in REVIEW_GATES.md. A list that recorded an
 *    approval would be an approval nobody gave.
 *  - **The tool**, on a repository built here for the purpose: a keyed JSON file is read, an added Arabic line is found with its key, an
 *    added English line is not, and a line that was already on `main` is not. The app checkouts are not in this repository, so what cannot
 *    be checked here is that the list is COMPLETE against the apps as they stand today -- that is what re-running the tool is for, and the
 *    list says at which commit of each app it was generated.
 */
class AppArabicStringsAreOnTheReaderListTest extends TestCase
{
    private const LIST = 'docs/gcc/ARABIC_TEXT_FOR_REVIEW.md';

    private const TOOL = 'docs/gcc/tools/list_arabic_strings.py';

    private const APPS = ['lavkooapp', 'lavkooappseller'];

    public function test_the_list_holds_a_section_for_each_app_with_its_strings(): void
    {
        $rows = $this->appRowsOfTheList();

        foreach (self::APPS as $app) {
            $this->assertArrayHasKey($app, $rows, $app . ' has no section on the reader list');
            $this->assertNotEmpty($rows[$app], $app . ' has a section with no string in it, which reads as "nothing to review"');
        }
    }

    public function test_every_row_of_those_sections_names_a_file_a_key_and_text_that_is_arabic(): void
    {
        foreach ($this->appRowsOfTheList() as $app => $rows) {
            foreach ($rows as $row) {
                [$branch, $file, $key, $text] = $row;

                $this->assertNotSame('', $branch, $app . ': a row names no branch, so nobody can find the string');
                $this->assertStringContainsString('assets/language', $file, $app . ': a row names a file that is not a translation file: ' . $file);
                $this->assertNotSame('``', $key, $app . ': a row names no key');
                $this->assertMatchesRegularExpression(
                    '/[\x{0600}-\x{06FF}]/u',
                    $text,
                    $app . ': the text of ' . $key . ' holds no Arabic character, so it is not a string for this reader',
                );
            }
        }
    }

    public function test_the_list_still_records_no_approval_of_its_own(): void
    {
        $text = $this->contentsOf(path: self::LIST);

        $this->assertStringContainsString(
            'Nothing here has been read by a native reader',
            $text,
            'a list of text awaiting a reader must say that it is awaiting one',
        );
        $this->assertStringContainsString(
            'REVIEW_GATES.md',
            $text,
            'the outcome of a reading belongs in the register, and the list has to say so rather than hold one',
        );
    }

    /** The register must point at the list for the apps too, or the reviewer is sent to the app repositories as before. */
    public function test_the_review_register_no_longer_sends_the_reader_to_the_app_repositories(): void
    {
        $register = $this->contentsOf(path: 'docs/gcc/REVIEW_GATES.md');

        $this->assertStringNotContainsString(
            'The Arabic text of the apps is not in the generated list',
            $register,
            "the register still records the gap this closed; a register that disagrees with the list is worse than either",
        );
        $this->assertStringContainsString('ARABIC_TEXT_FOR_REVIEW.md', $register, 'the register must link the list it sends a reviewer to');
    }

    public function test_the_tool_finds_an_added_arabic_line_of_a_keyed_json_file_and_nothing_else(): void
    {
        $repository = $this->anAppShapedRepository();

        try {
            $output = $this->toolOn($repository);

            $this->assertStringContainsString('`platform_admin_paused`', $output, 'the added Arabic line was not found at all');
            $this->assertStringContainsString('هذا السوق متوقف', $output, 'the text of the added line is not on the list');
            $this->assertStringNotContainsString('english_only', $output, 'a line with no Arabic in it was listed');
            $this->assertStringNotContainsString('already_on_main', $output, 'a line that is already on main was listed as added');
            $this->assertStringContainsString('1 line(s) with Arabic text', $output, 'the count does not match the one line that was added');
        } finally {
            $this->remove($repository);
        }
    }

    public function test_the_tool_reads_a_branch_nobody_named(): void
    {
        $repository = $this->anAppShapedRepository(branch: 'origin/somebody-elses-branch');

        try {
            $this->assertStringContainsString(
                'somebody-elses-branch',
                $this->toolOn($repository),
                'only a named branch is read, so a string on any other branch reaches no reader',
            );
        } finally {
            $this->remove($repository);
        }
    }

    /**
     * A repository shaped like one of the apps: a `main` with a translation file, and one branch under `refs/remotes/origin` that adds
     * three lines to it, of which one is Arabic. Local refs are written straight into refs/remotes/origin, so no second clone and no
     * network is needed.
     */
    private function anAppShapedRepository(string $branch = 'origin/gcc/development'): string
    {
        $directory = sys_get_temp_dir() . '/arabic-list-' . getmypid() . '-' . substr(md5($branch), 0, 8);
        $this->remove($directory);
        mkdir($directory . '/assets/language', 0o777, true);

        $git = 'git -C ' . escapeshellarg($directory) . ' -c user.email=t@example.test -c user.name=T ';
        exec($git . 'init --quiet --initial-branch=main');

        file_put_contents($directory . '/assets/language/ar.json', "{\n  \"already_on_main\": \"مرحبا\"\n}\n");
        exec($git . 'add -A && ' . $git . 'commit --quiet -m first');
        exec($git . 'update-ref refs/remotes/origin/main refs/heads/main');

        file_put_contents(
            $directory . '/assets/language/ar.json',
            "{\n  \"already_on_main\": \"مرحبا\",\n  \"platform_admin_paused\": \"هذا السوق متوقف\",\n  \"english_only\": \"Paused\"\n}\n",
        );
        exec($git . 'add -A && ' . $git . 'commit --quiet -m second');
        exec($git . 'update-ref refs/remotes/' . escapeshellarg($branch) . ' refs/heads/main');

        return $directory;
    }

    private function toolOn(string $repository): string
    {
        $command = 'python3 -I ' . escapeshellarg($this->repositoryRoot() . '/' . self::TOOL)
            . ' --apps ' . escapeshellarg('fixture=' . $repository) . ' 2>&1';
        exec($command, $output, $status);

        $text = implode("\n", $output);
        $this->assertSame(0, $status, 'the tool exited ' . $status . ":\n" . $text);

        return $text;
    }

    /**
     * The rows of the apps' sections of the list, by app.
     *
     * @return array<string, list<array{string, string, string, string}>>
     */
    private function appRowsOfTheList(): array
    {
        $rows = [];
        $app = null;

        foreach (explode("\n", $this->contentsOf(path: self::LIST)) as $line) {
            if (preg_match('/^### (\S+)/', $line, $match) === 1) {
                $app = $match[1];
                $rows[$app] = $rows[$app] ?? [];

                continue;
            }
            if ($app === null || preg_match('/^\| `(origin\/[^`]+)` \| `([^`]+)` \| `?([^|`]*)`? \| (.+) \|$/u', $line, $match) !== 1) {
                continue;
            }

            $rows[$app][] = [$match[1], $match[2], trim($match[3]), trim($match[4])];
        }

        $this->assertNotEmpty($rows, 'no section of an app was read out of the list');

        return $rows;
    }

    private function contentsOf(string $path): string
    {
        $full = $this->repositoryRoot() . '/' . $path;
        $this->assertFileExists($full, $path . ' is not in the repository');

        return (string) file_get_contents($full);
    }

    private function remove(string $directory): void
    {
        if (is_dir($directory)) {
            exec('rm -rf ' . escapeshellarg($directory));
        }
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
