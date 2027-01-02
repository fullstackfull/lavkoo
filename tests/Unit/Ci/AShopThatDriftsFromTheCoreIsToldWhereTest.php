<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** The repository of a shop is the core under other names, but for what its allowed list says. The script that compares the two is run on two small repositories. */
class AShopThatDriftsFromTheCoreIsToldWhereTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir() . '/drift-' . bin2hex(random_bytes(4));
        $this->write('names.tsv', "corename\tshopname\nCorename\tShopname\nالأصل\tمتجر العمق\n");
        $this->write('allowed.txt', "config/home.php   # the profile of the shop\nlang/*\nnothing/here.php\n");
        $this->repository('core', [
            'app/Corename.php' => '<?php // corename, Corename, الأصل',
            'app/Same.php' => '<?php',
            'app/Changed.php' => '<?php // one',
            'lib/wrapped.dart' => 'corename(one, two);',
            'app/Forgotten.php' => '<?php // the shop never had it',
            'config/home.php' => '<?php return 1;',
            'picture.bin' => "\0corename",
            'empty.txt' => '',
            'database/data/only-in-this-shop/markets.json' => '{"markets": []}',
        ]);
        $this->repository('shop', [
            'app/Shopname.php' => '<?php // shopname, Shopname, متجر العمق',
            'app/Same.php' => '<?php',
            'app/Changed.php' => '<?php // two',
            'lib/wrapped.dart' => "shopname(\n  one,\n  two,\n);",
            'app/Own.php' => '<?php // of the shop alone',
            'config/home.php' => '<?php return 2;',
            'lang/ar/words.php' => '<?php return [];',
            'picture.bin' => "\0corename",
            'empty.txt' => '',
            '.env.live' => 'A_SETTING=of the shop',
            'certificates/its.key' => 'not compared',
        ]);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-r', $this->folder]))->run();

        parent::tearDown();
    }

    public function test_what_is_not_allowed_is_named_and_the_names_of_the_shop_are_no_drift(): void
    {
        $asked = $this->asked();

        $this->assertSame(0, $asked->getExitCode(), $asked->getErrorOutput());
        $this->assertSame(<<<'SAID'
            Differs from the core: 1 (1 allowed)
              app/Changed.php
            Is absent from the shop: 1 (0 allowed)
              app/Forgotten.php
            Stands in the shop alone: 1 (1 allowed)
              app/Own.php
            Differ in their spaces and line breaks alone: 1
            Allowed, but nothing there differs any more: nothing/here.php

            SAID, $asked->getOutput());
    }

    public function test_what_the_core_holds_for_itself_alone_is_drift_where_a_shop_has_it(): void
    {
        $this->assertStringNotContainsString('only-in-this-shop', $this->asked()->getOutput());

        $this->repository('shop', ['database/data/only-in-this-shop/markets.json' => '{"markets": []}']);
        $this->assertStringContainsString("Stands in the shop alone: 2 (1 allowed)\n  app/Own.php\n  database/data/only-in-this-shop/markets.json", $this->asked()->getOutput());
    }

    public function test_it_only_stops_somebody_who_asks_it_to(): void
    {
        $this->assertSame(1, $this->asked('--strict')->getExitCode());

        $this->write('allowed.txt', "app/*\nconfig/home.php\nlang/\n");
        $this->assertSame(0, $this->asked('--strict')->getExitCode());
    }

    public function test_the_core_is_read_as_it_was_when_the_shop_was_brought_to_it(): void
    {
        $then = trim($this->ran('core', 'git', 'rev-parse', 'HEAD'));
        $this->repository('core', ['app/Same.php' => '<?php // moved on since']);

        $this->assertStringContainsString('app/Same.php', $this->asked()->getOutput());
        $this->assertStringNotContainsString('app/Same.php', $this->asked("--at=$then")->getOutput());
    }

    public function test_a_question_that_cannot_be_read_is_not_answered_with_no_drift(): void
    {
        $this->assertSame(2, $this->asked('--at=nowhere')->getExitCode());

        $this->write('names.tsv', "corename shopname\n");
        $this->assertSame(2, $this->asked()->getExitCode());
    }

    private function asked(string ...$more): Process
    {
        $asked = new Process(['php', dirname(__DIR__, 3) . '/scripts/ci/drift-from-the-core.php', "--core={$this->folder}/core", "--shop={$this->folder}/shop",
            "--names={$this->folder}/names.tsv", "--allowed={$this->folder}/allowed.txt", ...$more]);
        $asked->run();

        return $asked;
    }

    /** @param array<string, string> $files */
    private function repository(string $name, array $files): void
    {
        foreach ($files as $path => $text) {
            $this->write("$name/$path", $text);
        }
        $this->ran($name, 'git', 'init', '-q');
        $this->ran($name, 'git', 'add', '-A', '-f');
        $this->ran($name, 'git', '-c', 'user.name=Test', '-c', 'user.email=test@example.test', '-c', 'commit.gpgsign=false', 'commit', '-qm', 'files');
    }

    private function ran(string $repository, string ...$words): string
    {
        return (new Process($words, "{$this->folder}/$repository"))->mustRun()->getOutput();
    }

    private function write(string $path, string $text): void
    {
        is_dir(dirname("{$this->folder}/$path")) || mkdir(dirname("{$this->folder}/$path"), 0777, true);
        file_put_contents("{$this->folder}/$path", $text);
    }
}
