<?php

namespace Tests\Support;

use FilesystemIterator;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The statements of a PHP file, by the method each one stands in: what a census reads when it asks WHERE something is done and how often.
 *
 * Read from tokens, so that a comment that describes a call is not one, and joined without spaces, so that a call that is written over ten
 * lines is one text. A statement ends at its semicolon or at a brace: the condition of an `if` is one, and so is each line of its body. A
 * closure belongs to the method it is written in, and what stands outside every method is under `(file)`.
 */
final class MethodStatements
{
    private const OUTSIDE_EVERY_METHOD = '(file)';

    /** The words that would run into the next one without the space between them. */
    private const WORDS = [T_NEW, T_RETURN, T_STATIC, T_FN, T_AS, T_INSTANCEOF, T_ECHO, T_THROW, T_CLONE, T_USE];

    /** @return array<string, list<string>> */
    public static function of(string $path): array
    {
        $statements = [];
        $method = self::OUTSIDE_EVERY_METHOD;
        $declared = null;
        $openedAt = [];
        $depth = 0;
        $statement = '';
        $tokens = array_values(array_filter(PhpToken::tokenize((string) file_get_contents($path)), static fn (PhpToken $token): bool => !$token->isIgnorable()));

        foreach ($tokens as $position => $token) {
            if ($token->is(T_FUNCTION) && ($tokens[$position + 1] ?? null)?->is(T_STRING)) {
                $declared = $tokens[$position + 1]->text;
            }

            if (!in_array($token->text, ['{', '}', ';'], true)) {
                $depth += (int) $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]);
                $statement .= $token->text . ($token->is(self::WORDS) ? ' ' : '');
                continue;
            }

            $opensAMethod = $token->text === '{' && $declared !== null;
            if ($statement !== '' && !$opensAMethod) {
                $statements[$method][] = $statement;
            }
            $statement = '';

            if ($token->text === '{') {
                $depth++;
            }
            if ($opensAMethod) {
                $openedAt[] = [$method, $depth];
                $method = $declared;
            }
            if ($token->text === '}') {
                if ($openedAt !== [] && end($openedAt)[1] === $depth) {
                    [$method] = array_pop($openedAt);
                }
                $depth--;
            }
            $declared = null;
        }

        return $statements;
    }

    /**
     * The same for every class under some directories of the application, by `path::method`.
     *
     * @param list<string> $directories relative to the root of the project
     * @param string $mentioning a pattern without which a file holds nothing the census asks about, so that it is not read any further
     * @return array<string, list<string>>
     */
    public static function under(array $directories, string $mentioning): array
    {
        $statements = [];

        foreach ($directories as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php' || preg_match($mentioning, (string) file_get_contents($file->getPathname())) !== 1) {
                    continue;
                }
                foreach (self::of($file->getPathname()) as $method => $ofTheMethod) {
                    $statements[str_replace(base_path() . '/', '', $file->getPathname()) . '::' . $method] = $ofTheMethod;
                }
            }
        }
        ksort($statements);

        return $statements;
    }
}
