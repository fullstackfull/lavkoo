<?php

namespace Tests\Support;

use Symfony\Component\Process\Process;

/**
 * A `gh` that answers from a list the test wrote, first on the PATH of the tool under test.
 *
 * The tools that read CI ask GitHub through `gh api <path>`. A test of one of them that reached GitHub would read whatever the pull requests
 * hold that day and would pass or fail for reasons of its own. This program answers the questions a test wrote answers for, refuses every
 * other one with the exit code the real one gives for a path that does not exist, refuses anything that is not a plain read, and keeps what it
 * was asked.
 */
trait StandsInForGithub
{
    private string $desk;

    private function openTheDesk(): void
    {
        $this->desk = sys_get_temp_dir() . '/github-' . bin2hex(random_bytes(6));
        mkdir($this->desk);
        touch($this->desk . '/asked');
        file_put_contents($this->desk . '/gh', <<<'SH'
            #!/bin/sh
            printf '%s\n' "$*" >> "$(dirname "$0")/asked"
            [ "$1" = api ] && [ $# -eq 2 ] || exit 64
            answer="$(dirname "$0")/$(printf '%s' "$2" | md5sum | cut -c1-32)"
            rm "$answer.refused" 2>/dev/null && exit 1
            cat "$answer" 2>/dev/null

            SH);
        chmod($this->desk . '/gh', 0755);
    }

    private function closeTheDesk(): void
    {
        (new Process(['rm', '-rf', $this->desk]))->run();
    }

    /** @param array<string, array<mixed>|string> $answers path => what GitHub answers to it; a string is sent as it stands */
    private function githubAnswers(array $answers): void
    {
        foreach ($answers as $path => $answer) {
            file_put_contents(
                $this->desk . '/' . md5($path),
                is_string($answer) ? $answer : json_encode($answer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            );
        }
    }

    /** The next time this path is asked for GitHub fails, and the time after that it answers. */
    private function githubRefusesOnce(string $path): void
    {
        touch($this->desk . '/' . md5($path) . '.refused');
    }

    /** @param list<string> $command a tool of this repository and what it is given */
    private function runBesideTheDesk(array $command): Process
    {
        $process = new Process([PHP_BINARY, ...$command], dirname(__DIR__, 2), ['PATH' => $this->desk . ':' . getenv('PATH')]);
        $process->setTimeout(120);
        $process->run();

        return $process;
    }

    /** @return list<string> every call of `gh`, as it was made */
    private function askedOfGithub(): array
    {
        return file($this->desk . '/asked', FILE_IGNORE_NEW_LINES) ?: [];
    }
}
