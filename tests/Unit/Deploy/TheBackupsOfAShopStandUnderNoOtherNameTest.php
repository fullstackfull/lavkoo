<?php

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** The script an owner runs before a deployment spoke of another shop, and put its folders beside this one under that shop's trade (DEF-PORT-225). */
class TheBackupsOfAShopStandUnderNoOtherNameTest extends TestCase
{
    private const SCRIPTS = __DIR__ . '/../../../scripts/deploy';

    /** Asks the tool itself where a deployment that names no folder keeps what it replaces. */
    private const WHERE_A_DEPLOYMENT_KEEPS_IT = <<<'PHP'
        eval(preg_replace(['/^#!.*\n<\?php/', '/^declare.*$/m', '/^exit\(.*$/m'], '', file_get_contents($argv[1])));
        echo (new ReflectionMethod('Deploy', 'backupDirectory'))->invoke(new Deploy(), $argv[2], []);
        PHP;

    private string $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = sys_get_temp_dir() . '/names-of-backups-' . bin2hex(random_bytes(4));
        mkdir($this->site . '/app', 0755, true);
        file_put_contents($this->site . '/app/artisan', "<?php\n");
        file_put_contents($this->site . '/app/.env', "DB_CONNECTION=mysql\n");
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->site]))->run();
        parent::tearDown();
    }

    public function test_the_help_speaks_of_the_shop(): void
    {
        $help = $this->execute(['bash', self::SCRIPTS . '/backup.sh', '--help']);

        $this->assertStringContainsString('A full backup of the shop and its database', $help->getOutput());
        $this->assertDoesNotMatchRegularExpression('/pharmacy|KSA/i', $help->getOutput());
    }

    public function test_a_first_backup_and_a_first_deployment_open_folders_that_name_no_trade(): void
    {
        $this->assertSame(0, $this->execute($this->aBackup())->getExitCode());
        $this->assertStringStartsWith($this->site . '/shop-deploy-backups/', $this->execute($this->aDeployment())->getOutput());

        $this->assertSame(['app', 'shop-backups', 'shop-deploy-backups'], array_values(array_diff(scandir($this->site), ['.', '..'])));
    }

    /** A deployment that did not finish is looked for beside the next one, so a server that has a history goes on where it stands. */
    public function test_a_server_with_backups_under_the_earlier_name_goes_on_with_them(): void
    {
        mkdir($this->site . '/pharmacy-backups');
        mkdir($this->site . '/pharmacy-deploy-backups/20261101-100000', 0755, true);

        $this->assertSame(0, $this->execute($this->aBackup())->getExitCode());
        $this->assertStringStartsWith($this->site . '/pharmacy-deploy-backups/', $this->execute($this->aDeployment())->getOutput());

        $this->assertSame(['app', 'pharmacy-backups', 'pharmacy-deploy-backups'], array_values(array_diff(scandir($this->site), ['.', '..'])));
    }

    public function test_the_reading_of_a_server_looks_where_the_deployment_wrote(): void
    {
        foreach (['shop-deploy-backups', 'pharmacy-deploy-backups'] as $folder) {
            mkdir("{$this->site}/{$folder}/20261101-100000", 0755, true);
            file_put_contents("{$this->site}/{$folder}/20261101-100000/applied.json", json_encode(['app' => realpath($this->site . '/app'), 'complete' => false]));

            $reading = $this->execute(['php', self::SCRIPTS . '/server-reading.php', '--app=' . $this->site . '/app', '--out=' . $this->site . '/reading.json']);

            $this->assertStringContainsString("/{$folder}/20261101-100000/applied.json did not finish", $reading->getErrorOutput());
        }
    }

    /** @return list<string> */
    private function aBackup(): array
    {
        return ['bash', self::SCRIPTS . '/backup.sh', '--app=' . $this->site . '/app', '--files-only', '--force-low-disk'];
    }

    /** @return list<string> */
    private function aDeployment(): array
    {
        return ['php', '-r', self::WHERE_A_DEPLOYMENT_KEEPS_IT, '--', self::SCRIPTS . '/deploy.php', realpath($this->site . '/app')];
    }

    /** @param list<string> $command */
    private function execute(array $command): Process
    {
        $process = new Process($command);
        $process->run();

        return $process;
    }
}
