<?php

namespace Tests\Support;

/**
 * One method's body, read as TEXT.
 *
 * The guards that say a file hands a write over rather than making it have to read the method and not the file:
 * `App\Utils\CustomerManager` holds a delegate of the wallet write and a delegate of the points write, and each of those
 * methods has a rule of its own. They also have to read the CODE and not the prose -- every one of these methods describes
 * in its docblock the write it used to make, so a rule read over the comments would be answered by the description of the
 * defect.
 *
 * Shared by {@see \Tests\Unit\Wallet\OneWalletWriterTest} and {@see \Tests\Unit\Loyalty\OnePointsWriterTest}, which ask the
 * same question of the two balances.
 */
final class MethodSource
{
    /** One method's body, brace by brace, so that a rule about a method is not answered by its neighbour. '' when there is no such method. */
    public static function bodyOf(string $file, string $method): string
    {
        $source = (string) file_get_contents(base_path($file));
        $at = strpos($source, ' function ' . $method . '(');
        if ($at === false) {
            return '';
        }

        $open = strpos($source, '{', $at);
        if ($open === false) {
            return '';
        }

        $depth = 0;
        for ($cursor = $open; $cursor < strlen($source); $cursor++) {
            $depth += (int) ($source[$cursor] === '{') - (int) ($source[$cursor] === '}');
            if ($depth === 0) {
                return substr($source, $open, $cursor - $open + 1);
            }
        }

        return '';
    }

    /**
     * The code with its comments taken out and its string literals left in place: one of the forms a copy of a balance write
     * takes is `update(['wallet_balance' => ...])`, and that is a string.
     *
     * A fragment is prefixed with `<?php` before it is tokenised, because PHP reads a body on its own as inline HTML and
     * would hand back nothing -- which would make every "this may not appear" rule pass without reading anything.
     */
    public static function withoutComments(string $source): string
    {
        $clean = '';
        foreach (@token_get_all(str_starts_with(ltrim($source), '<?php') ? $source : "<?php\n" . $source) ?: [] as $token) {
            if (!is_array($token)) {
                $clean .= $token;
                continue;
            }
            $clean .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? "\n" : $token[1];
        }

        return $clean;
    }
}
