<?php

namespace Tests\Support;

use Symfony\Component\Process\Process;

/**
 * A git repository of its own for a test that drives a script over real history, and the removal of it.
 *
 * The configuration of the machine is left out: a hook, a signing key or a default branch of whoever runs the tests would otherwise decide
 * what the script reads.
 */
trait WorksInAThrowawayRepository
{
    private const GIT_WITHOUT_THE_MACHINES_CONFIGURATION = ['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_NOSYSTEM' => '1'];

    private string $repository;

    private function startARepository(): void
    {
        $this->repository = sys_get_temp_dir() . '/throwaway-repository-' . bin2hex(random_bytes(6));
        mkdir($this->repository, 0755, true);
        $this->git('init', '-q', '-b', 'main');
        $configuration = ['user.email' => 'test@example.test', 'user.name' => 'Test', 'commit.gpgsign' => 'false', 'core.hooksPath' => '/dev/null'];
        foreach ($configuration as $key => $value) {
            $this->git('config', $key, $value);
        }
    }

    private function removeTheRepository(): void
    {
        (new Process(['rm', '-rf', $this->repository]))->run();
    }

    /**
     * Writes the files, commits them and answers the commit.
     *
     * @param array<string, string> $files
     */
    private function commit(array $files, string $message, string $day = '2026-12-01'): string
    {
        foreach ($files as $path => $contents) {
            $file = $this->repository . '/' . $path;
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }
            file_put_contents($file, $contents);
        }
        $this->git('add', '-A');

        return $this->dated($day, 'commit', '-q', '--allow-empty', '-m', $message);
    }

    /** Runs a git command that writes a commit on a day, and answers the commit. */
    private function dated(string $day, string ...$arguments): string
    {
        $date = "{$day}T12:00:00+00:00";
        $this->runInTheRepository(['git', ...$arguments], ['GIT_AUTHOR_DATE' => $date, 'GIT_COMMITTER_DATE' => $date])->mustRun();

        return $this->git('rev-parse', 'HEAD');
    }

    private function git(string ...$arguments): string
    {
        return trim($this->runInTheRepository(['git', ...$arguments])->mustRun()->getOutput());
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $environment
     */
    private function runInTheRepository(array $command, array $environment = []): Process
    {
        return new Process(
            command: $command,
            cwd: $this->repository,
            env: [...self::GIT_WITHOUT_THE_MACHINES_CONFIGURATION, 'GITHUB_ACTIONS' => 'false', ...$environment],
            timeout: 120,
        );
    }
}
