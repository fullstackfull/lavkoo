<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

/**
 * One shape of dead code, found in `RefundListener` and guarded here so it cannot come back: an `if ($v != 'A' && $v != 'B')` whose chain
 * later asks `elseif ($v == 'C')`. That arm can only be reached when the first condition was false, so `$v` IS 'A' or 'B', so a `C` that is
 * neither can never be chosen -- and whatever it was meant to do silently does not happen.
 *
 * It is worth a guard rather than a note because nothing else catches it. The code is valid, every static analyser this repository runs is
 * happy, the arm reads as deliberate to a reviewer, and no test fails: the behaviour it describes simply never occurs. In `RefundListener`
 * that cost a vendor the message written for a new refund request for as long as the chain existed; the vendor was sent the wording of a
 * staff status change instead, and the message the admin's screen offered for a new request could not be reached at all.
 *
 * Measured over `app/` and `Modules/` on 2026-12-07: ONE occurrence, the one that was repaired. This asserts that it is still none, and it
 * is deliberately narrow -- it reads the one shape it has seen, on one variable, with two exclusions and a literal comparison. It is not a
 * reachability analyser and does not claim to be.
 */
class NoChainExcludesItsOwnArmTest extends TestCase
{
    /** Where application code lives. `vendor/` is nobody's to repair, and tests may hold such a chain deliberately. */
    private const ROOTS = ['app', 'Modules'];

    /** `if ($v != 'A' && $v != 'B') { ... } else` -- the head of a chain that has excluded two values of one variable. */
    private const CHAIN_HEAD = '/if\s*\(\s*\$(\w+)\s*!=\s*\'([^\']+)\'\s*&&\s*\$\1\s*!=\s*\'([^\']+)\'\s*\)(?:.{0,1200}?)\}\s*else/s';

    public function test_no_if_chain_asks_for_a_value_it_has_already_excluded(): void
    {
        $unreachable = [];

        foreach ($this->phpFilesOfTheApplication() as $path) {
            $code = (string) file_get_contents($path);

            if (preg_match_all(self::CHAIN_HEAD, $code, $chains, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }

            foreach ($chains as $chain) {
                $unreachable = array_merge($unreachable, $this->armsNoValueCanReach(code: $code, chain: $chain, path: $path));
            }
        }

        $this->assertSame([], $unreachable, implode("\n", array_merge(
            ['An arm of an if/elseif chain cannot be reached, because the chain already excluded the value it asks for:'],
            $unreachable,
            ['Give the chain a `match` on the variable, or order the arms so each can be chosen. See RefundListener::theVendorsMessageFor().'],
        )));
    }

    /** The guard's own proof: the shape it looks for is found when it is there, so a green run means absence and not a broken regex. */
    public function test_the_guard_finds_the_shape_it_looks_for(): void
    {
        $chainWithADeadArm = <<<'PHP'
        <?php
        if ($status != 'rejected' && $status != 'refunded') {
            $key = 'status_change';
        } elseif ($status == 'rejected') {
            $key = 'rejection';
        } elseif ($status == 'a_new_request') {
            $key = 'the message nobody receives';
        } else {
            $key = 'refund';
        }
        PHP;

        $this->assertSame(
            ["a/file.php: \$status is already known to be 'rejected' or 'refunded' where the chain asks for 'a_new_request'"],
            $this->armsOf($chainWithADeadArm, 'a/file.php'),
        );
    }

    public function test_the_guard_passes_a_chain_whose_arms_can_all_be_reached(): void
    {
        $soundChain = <<<'PHP'
        <?php
        if ($status != 'rejected' && $status != 'refunded') {
            $key = 'status_change';
        } elseif ($status == 'rejected') {
            $key = 'rejection';
        } else {
            $key = 'refund';
        }
        PHP;

        $this->assertSame([], $this->armsOf($soundChain, 'a/file.php'));
    }

    /** @return list<string> */
    private function armsOf(string $code, string $path): array
    {
        $found = [];

        if (preg_match_all(self::CHAIN_HEAD, $code, $chains, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === 0) {
            return $found;
        }

        foreach ($chains as $chain) {
            $found = array_merge($found, $this->armsNoValueCanReach(code: $code, chain: $chain, path: $path));
        }

        return $found;
    }

    /**
     * @param array<int, array{0: string, 1: int}> $chain the CHAIN_HEAD match, with offsets
     *
     * @return list<string> one line per arm that no value can reach
     */
    private function armsNoValueCanReach(string $code, array $chain, string $path): array
    {
        [$variable, $first, $second] = [$chain[1][0], $chain[2][0], $chain[3][0]];
        $rest = substr($code, $chain[0][1] + strlen($chain[0][0]), 800);
        $dead = [];

        preg_match_all('/elseif\s*\(\s*\$' . preg_quote($variable, '/') . '\s*==\s*\'([^\']+)\'\s*\)/', $rest, $arms);

        foreach ($arms[1] as $asked) {
            if ($asked !== $first && $asked !== $second) {
                $dead[] = "{$path}: \${$variable} is already known to be '{$first}' or '{$second}' where the chain asks for '{$asked}'";
            }
        }

        return $dead;
    }

    /** @return list<string> */
    private function phpFilesOfTheApplication(): array
    {
        $files = [];

        foreach (self::ROOTS as $root) {
            $directory = base_path($root);

            if (!is_dir($directory)) {
                continue;
            }

            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }
}
