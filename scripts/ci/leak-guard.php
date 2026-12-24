#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace LeakGuard;

/**
 * Refuses a change that ADDS something that must not be committed: a credential, a private key, an environment file, a database dump,
 * a binary it cannot read, or the phone number or e-mail address of what looks like a real person.
 *
 * It is a pattern check, not a promise: it recognises the shapes below, and a person reading what is committed remains the control.
 * What it does read is every line the change adds, commit by commit (a secret that is added and removed again in the same range is
 * still in the pushed history and still needs rotating) and as one net difference (which also covers what a merge resolved). A gzip
 * stream named `.gz` is expanded first and read whole, because compressing a file is not a reason for nobody to read it. It never
 * prints the text it matched, only where it found it and which rule, because a log that quotes a leaked secret is a second leak.
 *
 *   php scripts/ci/leak-guard.php --base=<revision> [--head=<revision>] [--root=<repository>] [--allow=<file>]
 *
 * A base of all zeros (what a push that creates a branch reports) means "everything reachable from head".
 *
 * A false alarm is accepted with a reasoned entry in the allow file (default: scripts/ci/leak-guard-allow.json):
 *
 *   {"allow": [{"rule": "email-address", "path": "docs/team/*.md", "line": 12, "reason": "the shared support mailbox, not a person"}]}
 *
 * `rule` and `reason` are required (an entry without a reason is ignored), `path` is a shell pattern, `line` is optional and narrows
 * the exception to one line (without it the rule is silenced for every line of the matching files).
 *
 * Exit status: 0 nothing found, 1 findings, 2 it could not run.
 */
final class Scanner
{
    public const EMPTY_TREE = '4b825dc642cb6eb9a060e54bf8d69288fbee4904';

    /** More than this many commits in one range and only the newest are read one by one (the net difference still covers them all). */
    private const MAX_COMMITS = 500;

    /** A file or diff bigger than this is not read: it is reported, because an unread file is not a clean one. */
    private const MAX_BYTES = 8_000_000;

    /** What a binary file may be without being read: media and fonts carry no text worth reading. */
    private const MEDIA = '/\.(png|jpe?g|gif|webp|avif|ico|bmp|woff2?|ttf|otf|eot|pdf|mp3|mp4|webm|ogg|wav)$/i';

    /**
     * A container whose contents are text somebody compressed, and which is therefore EXPANDED and read rather than reported as a file
     * nobody read.
     *
     * Before this, every gzipped run log committed as audit evidence came back `binary-not-scanned` -- fifteen of them on one change --
     * and the only ways out were an allow entry per file, which excuses the file rather than reading it, or deleting the evidence. Both
     * leave the same hole: a credential inside a `.gz` would be reported as unread and then allow-listed away. Expanding it closes the
     * hole in the direction that makes the guard stricter: the bytes are now subject to every content rule.
     *
     * `.sql.gz`, `.tar.gz` and `.tgz` keep their own file-name rules (`database-dump`, `archive`) whatever is inside them: a dump stays
     * refused by its name, and reading it is not a way to accept it.
     */
    private const COMPRESSED = '/\.gz$/i';

    /** Fake by policy: fixtures hold made-up people, and the language files hold words. Real keys and tokens are still refused there. */
    private const FIXTURES = '#^(tests/.*\.php|resources/lang/)#';

    /** Generated or vendored text, where addresses, numbers and key-like strings are somebody else's. */
    private const VENDORED = '#(^|/)(composer\.(lock|json)|package(-lock)?\.json|yarn\.lock|pnpm-lock\.yaml)$|\.min\.(js|css)$|^(public|resources)/(assets|packages|js|css|vendor)/|^public/Modules/#';

    /** Documentation shows examples; but recorded provider evidence is data, and it gets every rule. */
    private const DOCUMENTATION = '#^docs/(?!integrations/recorded-schemas/).*\.md$#';

    /**
     * A mobile number of the five markets beside Saudi Arabia, by each country's own numbering plan: the Emirates 5 and eight digits,
     * Kuwait 5, 6 or 9 and seven, Qatar 3, 5, 6 or 7 and seven, Bahrain 3 and seven, Oman 7 or 9 and seven.
     *
     * The platform serves six markets and this scanner knew one of them, so a real Emirati or Kuwaiti customer's number added to a tracked
     * file broke no rule anywhere in the programme while a Saudi one was refused. That is the gap this closes, and it is a personal-data
     * gap and not a theoretical one: the apps' port of this same scanner found that an Emirati number passed every rule it had.
     *
     * Unlike the Saudi rule beside it, none of these has a bare LOCAL branch. Saudi numbers are matched in the `05...` form as well,
     * because that form is unmistakable at ten digits; a bare eight-digit Kuwaiti or Qatari number is not, and reading every such run of
     * digits as a telephone number would refuse order totals, stock counts and identifiers. These therefore require the country code,
     * which is also how a number of these markets is actually written down. Arabic-Indic and Persian digits are handled for free: the
     * line is put through `withAsciiDigits()` before any rule sees it.
     */
    private const GCC_MOBILE = '/(?<![\d.])(?:(?:\+?971|00971)[\s\-]?5(?:[\s\-]?\d){8}|(?:\+?965|00965)[\s\-]?[569](?:[\s\-]?\d){7}|(?:\+?974|00974)[\s\-]?[3567](?:[\s\-]?\d){7}|(?:\+?973|00973)[\s\-]?3(?:[\s\-]?\d){7}|(?:\+?968|00968)[\s\-]?[79](?:[\s\-]?\d){7})(?!\d)/';

    /** Files where `KEY=value` and `key: value` carry configuration without quotes. */
    private const CONFIGURATION = '#(^|/)(\.env[^/]*|[^/]*\.env|\.npmrc|\.netrc|Dockerfile|docker-compose[^/]*|[^/]*\.(ini|ya?ml|conf|cnf|sh|properties|toml))$#i';

    private const SECRET_WORDS = 'pass(?:word|phrase|wd)?|secret|api[_\-]?key|access[_\-]?key|access[_\-]?token|auth[_\-]?token|bearer|token|private[_\-]?key|credential';

    /** A value that is plainly a placeholder or a reference is not a credential. */
    private const PLACEHOLDER = '/example|change[_\-]?me|placeholder|your[_\-]|x{4,}|\*{4,}|•|redacted|dummy|sample|\{\{|\$\{|<[^>]+>|%s|\benv\(|\bconfig\(|\bnull\b|^(true|false|none|secret|password|token)$/i';

    /** Laravel validation rules such as `required|string|max:255`. */
    private const RULE_GRAMMAR = '/^[a-z_]+(:[^|]*)?(\|[a-z_]+(:[^|]*)?)*$/';

    /** A date or a moment in time, whole: `2026-11-17`, `2026-11-17T14:00:00Z`, `2026-11-17 14:00:00`, with an offset or fractions. */
    private const MOMENT = '/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?(?:Z|[+\-]\d{2}:?\d{2})?)?$/';

    /** @var list<string> domains whose addresses are not people */
    private const HARMLESS_DOMAINS = ['example.com', 'example.org', 'example.net', 'example.test', 'localhost', 'anthropic.com', 'noreply.github.com'];

    private const HARMLESS_TOP_LEVEL = ['test', 'invalid', 'local', 'example', 'localhost'];

    /** `logo@2x.png` is an image name, not an address. */
    private const ASSET_SUFFIX = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'css', 'js', 'map', 'json', 'php', 'html', 'htm', 'ico'];

    /** @var array<string, string> rule => path pattern (case-insensitive) */
    private const FILE_RULES = [
        'environment-file' => '#(^|/)\.env(\.(?!example$|sample$|dist$)[^/]+)?$|(^|/)[^/]+\.env$|(^|/)env\.(prod(uction)?|stag(e|ing)|live|pilot|local|dev(elopment)?|secrets?)$|(^|/)\.envrc$#i',
        'key-material' => '#\.(pem|p12|pfx|p8|jks|keystore|key|ppk|kdbx|ovpn|gpg)$|(^|/)id_(rsa|dsa|ecdsa|ed25519)$#i',
        'database-dump' => '#\.(sql|dump|bak|backup)(\.(gz|zip|bz2|xz|7z|zst))?$|\.(sqlite3?|db|mdb|accdb)$#i',
        'archive' => '#\.(zip|tar|tgz|7z|rar)$|\.tar\.(gz|bz2|xz)$#i',
        'credential-file' => '#(^|/)(\.htpasswd|\.npmrc|\.netrc|\.pgpass|auth\.json|credentials\.json|service-account[^/]*\.json)$#i',
        'runtime-output' => '#^(storage/app/fulfillment-evidence/|storage/logs/|build/)#',
    ];

    /** @var list<array{rule: string, path: string, line: int|null}> reasoned exceptions */
    private array $allowed = [];

    public function __construct(private readonly string $root, string $allowFile = '')
    {
        if ($allowFile !== '' && is_file($allowFile)) {
            $decoded = json_decode((string) file_get_contents($allowFile), true);
            foreach ((array) ($decoded['allow'] ?? []) as $entry) {
                if (isset($entry['rule'], $entry['path'], $entry['reason']) && trim((string) $entry['reason']) !== '') {
                    $this->allowed[] = ['rule' => (string) $entry['rule'], 'path' => (string) $entry['path'], 'line' => isset($entry['line']) ? (int) $entry['line'] : null];
                }
            }
        }
    }

    /**
     * @return list<array{path: string, line: int, rule: string, commit?: string}>
     * @throws \RuntimeException when git cannot produce the change
     */
    public function scan(string $base, string $head = 'HEAD'): array
    {
        $headSha = $this->revision($head);
        $all = preg_match('/^0+$/', $base) === 1;
        $from = $all ? self::EMPTY_TREE : $this->mergeBase($this->revision($base), $headSha);

        $findings = [];
        foreach ($this->scanDiff($from, $headSha) as $finding) {
            $findings[] = $finding;
        }

        $seen = array_flip(array_map(static fn (array $finding): string => $finding['path'] . '|' . $finding['rule'], $findings));
        foreach ($this->commitsToRead($all ? null : $from, $headSha) as $commit) {
            $parent = $this->parentOrEmptyTree($commit);
            foreach ($this->scanDiff($parent, $commit) as $finding) {
                if (!isset($seen[$finding['path'] . '|' . $finding['rule']])) {
                    $findings[] = $finding + ['commit' => substr($commit, 0, 10)];
                }
            }
        }

        return $this->withoutAllowed($findings);
    }

    /** @return list<string> the rules one added line breaks */
    public function rulesBrokenBy(string $path, string $line): array
    {
        $line = $this->withAsciiDigits($line);
        $broken = [];
        if (preg_match('/-----BEGIN (?:[A-Z]+ )?PRIVATE KEY-----/', $line) === 1) {
            $broken[] = 'private-key';
        }
        if ($this->containsKnownToken($line)) {
            $broken[] = 'api-token';
        }
        if (preg_match('/\beyJ[A-Za-z0-9_\-]{10,}\.eyJ[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}/', $line) === 1) {
            $broken[] = 'jwt';
        }
        if ($this->containsUrlCredentials($line)) {
            $broken[] = 'url-credentials';
        }

        $fixture = preg_match(self::FIXTURES, $path) === 1;
        $vendored = preg_match(self::VENDORED, $path) === 1;
        $documentation = preg_match(self::DOCUMENTATION, $path) === 1;

        if (!$fixture && !$vendored && !$documentation && $this->containsCredential($path, $line)) {
            $broken[] = 'credential-literal';
        }
        if (!$fixture && !$vendored && preg_match('/(?<![\d.])(?:\+?966|00966|0)[\s\-]?5(?:[\s\-]?\d){8}(?!\d)/', $line) === 1) {
            $broken[] = 'saudi-mobile-number';
        }
        if (!$fixture && !$vendored && preg_match(self::GCC_MOBILE, $line) === 1) {
            $broken[] = 'gcc-mobile-number';
        }
        if (!$fixture && !$vendored && $this->containsPersonalAddress($line)) {
            $broken[] = 'email-address';
        }

        return $broken;
    }

    /** @return list<string> the file-name rules a path breaks */
    public function rulesBrokenByName(string $path): array
    {
        return array_keys(array_filter(self::FILE_RULES, static fn (string $pattern): bool => preg_match($pattern, $path) === 1));
    }

    /** @return array<string, string> the file-name rules, for the test that keeps .gitignore in step with them */
    public static function fileRules(): array
    {
        return self::FILE_RULES;
    }

    // ── what a change contains ───────────────────────────────────────────────────────────────────────────────

    /** @return \Generator<int, array{path: string, line: int, rule: string}> */
    private function scanDiff(string $from, string $to): \Generator
    {
        foreach ($this->changedFiles($from, $to) as [$status, $path, $oldBlob, $newBlob]) {
            foreach ($this->rulesBrokenByName($path) as $rule) {
                yield ['path' => $path, 'line' => 0, 'rule' => $rule];
            }
            yield from $this->scanContent($status, $path, $oldBlob, $newBlob);
        }
    }

    /** @return \Generator<int, array{path: string, line: int, rule: string}> */
    private function scanContent(string $status, string $path, string $oldBlob, string $newBlob): \Generator
    {
        $isMedia = preg_match(self::MEDIA, $path) === 1;
        $compressed = preg_match(self::COMPRESSED, $path) === 1;
        // A patch between two compressed blobs says nothing a rule can read, so a modified container is read WHOLE. That reads more of
        // it than the change added, never less, which is the safe direction for a guard.
        $data = $compressed || $status === 'A'
            ? $this->read(['cat-file', 'blob', $newBlob])
            : $this->read(['diff', '--no-color', '--no-ext-diff', '--no-textconv', '--text', '--unified=0', $oldBlob, $newBlob]);

        if ($data === null) {
            yield ['path' => $path, 'line' => 0, 'rule' => 'oversized-not-scanned'];

            return;
        }
        if ($compressed) {
            $expanded = $this->expanded($data);
            if ($expanded === null) {
                yield ['path' => $path, 'line' => 0, 'rule' => 'binary-not-scanned'];

                return;
            }
            $data = $expanded;
            $status = 'A';
        }
        if (str_starts_with($data, "\xFF\xFE") || str_starts_with($data, "\xFE\xFF")) {
            $data = (string) mb_convert_encoding($data, 'UTF-8', 'UTF-16');
        }
        if (str_contains($data, "\0")) {
            if (!$isMedia) {
                yield ['path' => $path, 'line' => 0, 'rule' => 'binary-not-scanned'];
            }

            return;
        }

        foreach ($status === 'A' ? $this->numberedLines($data) : $this->addedLines($data) as [$number, $line]) {
            foreach ($this->rulesBrokenBy($path, $line) as $rule) {
                yield ['path' => $path, 'line' => $number, 'rule' => $rule];
            }
        }
    }

    /**
     * What a gzip stream holds, or null when it cannot be read as text with confidence.
     *
     * Null is yielded as `binary-not-scanned`, which is what an unread file is. It is returned when the bytes are not gzip at all (a
     * `.gz` name over something else), when zlib is absent, when the stream is broken, when expanding it would exceed what a file may
     * be, or -- the case that matters -- when what came out is SHORTER than the stream's own trailer says it should be. That last check
     * is why this cannot become a way past the guard: a truncated or multi-member stream that expanded only in part would otherwise be
     * read in part and then declared clean, and a secret in the unread half would pass. ISIZE is the length modulo 2^32, exact for
     * anything under the size bound above.
     */
    private function expanded(string $data): ?string
    {
        if (!str_starts_with($data, "\x1f\x8b") || strlen($data) < 18 || !function_exists('gzdecode')) {
            return null;
        }

        $text = @gzdecode($data);
        if (!is_string($text) || strlen($text) > self::MAX_BYTES) {
            return null;
        }

        $declared = unpack('V', substr($data, -4));

        return $declared !== false && strlen($text) % 4_294_967_296 === $declared[1] ? $text : null;
    }

    /** @return \Generator<int, array{0: int, 1: string}> every line of a file that was added whole */
    private function numberedLines(string $data): \Generator
    {
        foreach (explode("\n", $data) as $index => $line) {
            yield [$index + 1, rtrim($line, "\r")];
        }
    }

    /**
     * The added lines of a zero-context patch of one file. Everything before the first hunk header is the file header and is skipped,
     * so an added line that starts with '++' cannot be taken for one, and the line numbers come from the hunk headers.
     *
     * @return \Generator<int, array{0: int, 1: string}>
     */
    private function addedLines(string $patch): \Generator
    {
        $line = 0;
        $inHunk = false;
        foreach (explode("\n", $patch) as $row) {
            if (preg_match('/^@@ -\S+ \+(\d+)/', $row, $hunk) === 1) {
                $inHunk = true;
                $line = (int) $hunk[1] - 1;
            } elseif ($inHunk && str_starts_with($row, '+')) {
                $line++;
                yield [$line, rtrim(substr($row, 1), "\r")];
            }
        }
    }

    private function containsKnownToken(string $line): bool
    {
        return preg_match('/\b(?:A(?:KIA|SIA)[0-9A-Z]{16}|AIza[0-9A-Za-z_\-]{35}|gh[pousr]_[A-Za-z0-9]{36,}|github_pat_[A-Za-z0-9_]{40,}|glpat-[A-Za-z0-9_\-]{20,}|npm_[A-Za-z0-9]{36}|xox[baprs]-[A-Za-z0-9\-]{10,}|[sr]k_live_[0-9A-Za-z]{16,}|whsec_[A-Za-z0-9]{16,}|SG\.[A-Za-z0-9_\-]{16,}\.[A-Za-z0-9_\-]{16,}|sk-(?:ant-)?[A-Za-z0-9_\-]{32,}|SK[0-9a-f]{32}|\d{8,10}:AA[A-Za-z0-9_\-]{33})\b/', $line) === 1;
    }

    private function containsUrlCredentials(string $line): bool
    {
        if (preg_match_all('#[a-z][a-z0-9+.\-]*://[^/\s:@]+:([^/\s@]+)@[^\s/]+#i', $line, $matches) === 0) {
            return false;
        }

        foreach ($matches[1] as $password) {
            if (strlen($password) >= 6 && preg_match(self::PLACEHOLDER, $password) !== 1) {
                return true;
            }
        }

        return false;
    }

    /** `key => 'value'`, `key = value`, `key: value`, `define('KEY', 'value')`, `->setPassword('value')` and `Bearer value`, with a value that looks like a secret. */
    private function containsCredential(string $path, string $line): bool
    {
        $words = self::SECRET_WORDS;
        $quoted = preg_match_all('/(?<![A-Za-z0-9])[A-Za-z0-9_.\-\[\]]*(?:' . $words . ')[A-Za-z0-9_\-]*[\'"\]]*\s*(?:=>|=|:)\s*(?:\'([^\']*)\'|"([^"]*)")/i', $line, $assigned, PREG_SET_ORDER);
        $candidates = [];
        foreach ($assigned as $match) {
            $candidates[] = ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '');
        }

        if (preg_match_all('/\bdefine\s*\(\s*[\'"][^\'"]*(?:' . $words . ')[^\'"]*[\'"]\s*,\s*([\'"])([^\'"]+)\1/i', $line, $defined, PREG_SET_ORDER) > 0) {
            array_push($candidates, ...array_column($defined, 2));
        }
        if (preg_match_all('/->\s*(?:set)?(?:' . $words . ')\s*\(\s*([\'"])([^\'"]+)\1/i', $line, $called, PREG_SET_ORDER) > 0) {
            array_push($candidates, ...array_column($called, 2));
        }
        if (preg_match_all('/\bBearer\s+([A-Za-z0-9\-._~+\/]{20,}=*)/', $line, $bearer) > 0) {
            array_push($candidates, ...$bearer[1]);
        }
        if (preg_match(self::CONFIGURATION, $path) === 1) {
            if (preg_match_all('/(?<![A-Za-z0-9])[A-Za-z0-9_.\-]*(?:' . $words . ')[A-Za-z0-9_\-]*\s*[=:]\s*([^\s\'"#][^\s#]*)/i', $line, $bare) > 0) {
                array_push($candidates, ...$bare[1]);
            }
            if (preg_match('/\bpassword\s+(\S{6,})/i', $line, $netrc) === 1 && str_ends_with($path, '.netrc')) {
                $candidates[] = $netrc[1];
            }
        }
        unset($quoted);

        foreach ($candidates as $value) {
            if ($this->looksLikeSecret((string) $value)) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeSecret(string $value): bool
    {
        $value = trim($value, " \t'\"");

        // PHP's own interpolation contributes NO literal content, so it must contribute neither length nor entropy. Without this,
        // `$this->credential("gateways.{$name}")` was refused as a credential literal: reading a credential by its key path, flagged as
        // if the key path were the secret. It survived only the length-and-entropy branch below -- exactly 16 characters, no digits, no
        // capitals -- which is what that branch is for and what a key path should never reach.
        //
        // STRIPPED rather than added to PLACEHOLDER, which is the sibling fix and the weaker one: a placeholder entry would excuse the
        // WHOLE value, so a Stripe-style live key with an interpolated tail would stop being refused. Stripping leaves the half that IS
        // literal to be judged, so a partly assembled secret is still caught. `LeakGuardTest` holds a case for each direction, and it
        // assembles its examples from pieces at run time for the reason this very comment had to be rewritten: a file must not itself
        // contain anything this guard would refuse, and an illustrative key spelled out in full IS such a thing. The guard caught its
        // own source, under `api-token`, and it was right to.
        //
        // Brace interpolation only. A bare `"$name"` is deliberately left alone, because `$` is an ordinary character in a real password
        // and one of this guard's own test secrets contains two of them; stripping it would hide them.
        $value = (string) preg_replace('/\{\$[^}]*\}/', '', $value);

        // A moment in time is never a secret, and `token_expires_at` is a key the SECRET_WORDS list matches. The finding that sent me
        // here: the "No secret or personal data added" job of run 50443771623 refused `docs/gcc/platform-admin-fixtures/me.json:17`,
        // whose whole value is `2026-11-17T14:00:00Z` -- digits and letters, so the first entropy branch below passed it as a credential.
        // The expiry of a token is part of this API's contract and cannot be renamed, and the committed fixture is the server's own
        // answer, so neither side could be spelled differently to avoid the match.
        //
        // ANCHORED whole, and kept out of PLACEHOLDER on purpose: PLACEHOLDER matches anywhere in the value, so a `2026-11-17` entry
        // there would excuse `2026-11-17-Zq81-mailbox-pass-4417` as well. `LeakGuardTest` holds that line, still refused.
        if (strlen($value) < 8 || preg_match(self::PLACEHOLDER, $value) === 1 || preg_match(self::RULE_GRAMMAR, $value) === 1 || preg_match(self::MOMENT, $value) === 1) {
            return false;
        }
        if ($value[0] === '$' || str_contains($value, '(') || str_contains($value, '::') || preg_match('#^[a-z][a-z0-9+.\-]*://[^@\s]*$#i', $value) === 1) {
            return false;
        }

        $digits = preg_match('/\d/', $value) === 1;
        $letters = preg_match('/[A-Za-z]/', $value) === 1;
        $mixed = preg_match('/[a-z]/', $value) === 1 && preg_match('/[A-Z]/', $value) === 1 && preg_match('/[^A-Za-z0-9]/', $value) === 1;

        return ($digits && $letters) || $mixed || (strlen($value) >= 16 && $this->entropy($value) >= 3.5);
    }

    private function entropy(string $value): float
    {
        $entropy = 0.0;
        foreach (count_chars($value, 1) as $count) {
            $share = $count / strlen($value);
            $entropy -= $share * log($share, 2);
        }

        return $entropy;
    }

    private function containsPersonalAddress(string $line): bool
    {
        if (preg_match_all('/([A-Za-z0-9._%+\-]+)@([A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.([A-Za-z]{2,}))(?![A-Za-z0-9])/', $line, $matches, PREG_SET_ORDER) === 0) {
            return false;
        }

        foreach ($matches as [, $local, $domain, $topLevel]) {
            $domain = strtolower($domain);
            $topLevel = strtolower($topLevel);
            $harmless = $local === 'git'
                || in_array($topLevel, self::HARMLESS_TOP_LEVEL, true)
                || in_array($topLevel, self::ASSET_SUFFIX, true)
                || array_filter(self::HARMLESS_DOMAINS, static fn (string $known): bool => $domain === $known || str_ends_with($domain, '.' . $known)) !== [];
            if (!$harmless) {
                return true;
            }
        }

        return false;
    }

    /** Arabic-Indic and Persian digits are read as the digits they are. */
    private function withAsciiDigits(string $line): string
    {
        return strtr($line, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
    }

    /**
     * @param list<array{path: string, line: int, rule: string, commit?: string}> $findings
     * @return list<array{path: string, line: int, rule: string, commit?: string}>
     */
    private function withoutAllowed(array $findings): array
    {
        return array_values(array_filter($findings, function (array $finding): bool {
            foreach ($this->allowed as $entry) {
                if ($entry['rule'] === $finding['rule'] && fnmatch($entry['path'], $finding['path']) && ($entry['line'] === null || $entry['line'] === $finding['line'])) {
                    return false;
                }
            }

            return true;
        }));
    }

    // ── git ──────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return list<array{0: string, 1: string, 2: string, 3: string}> [status, path, old blob, new blob] of every added or modified file */
    private function changedFiles(string $from, string $to): array
    {
        $fields = explode("\0", (string) $this->read(['diff', '--raw', '-z', '--no-renames', '--diff-filter=AM', '--no-ext-diff', $from, $to]));
        $files = [];
        for ($index = 0; $index + 1 < count($fields); $index += 2) {
            if (preg_match('/^:(\d+) (\d+) ([0-9a-f]+) ([0-9a-f]+) ([AM])$/', $fields[$index], $meta) === 1 && $meta[2] !== '160000') {
                $files[] = [$meta[5], $fields[$index + 1], $meta[3], $meta[4]];
            }
        }

        return $files;
    }

    /** @return list<string> the non-merge commits of the range, oldest first */
    private function commitsToRead(?string $from, string $head): array
    {
        $range = $from === null ? [$head] : ["{$from}..{$head}"];
        $commits = array_values(array_filter(explode("\n", trim((string) $this->read(['rev-list', '--no-merges', '--reverse', ...$range])))));

        return count($commits) > self::MAX_COMMITS ? array_slice($commits, -self::MAX_COMMITS) : $commits;
    }

    private function parentOrEmptyTree(string $commit): string
    {
        $parent = trim((string) $this->read(['rev-parse', '--verify', '--quiet', $commit . '^{commit}^'], tolerateFailure: true));

        return preg_match('/^[0-9a-f]{40,64}$/', $parent) === 1 ? $parent : self::EMPTY_TREE;
    }

    private function revision(string $revision): string
    {
        if ($revision === '' || $revision[0] === '-') {
            throw new \RuntimeException("'{$revision}' is not a revision.");
        }

        $sha = trim((string) $this->read(['rev-parse', '--verify', '--quiet', $revision . '^{commit}'], tolerateFailure: true));
        if (preg_match('/^[0-9a-f]{40,64}$/', $sha) !== 1) {
            throw new \RuntimeException("'{$revision}' is not a commit this repository has (a shallow clone may be missing it).");
        }

        return $sha;
    }

    private function mergeBase(string $base, string $head): string
    {
        $mergeBase = trim((string) $this->read(['merge-base', $base, $head], tolerateFailure: true));

        return preg_match('/^[0-9a-f]{40,64}$/', $mergeBase) === 1 ? $mergeBase : throw new \RuntimeException("'{$base}' and the head have no common ancestor in this clone.");
    }

    /**
     * Runs git without a shell and returns what it printed, or null when it printed more than a file may be.
     *
     * @param list<string> $arguments
     */
    private function read(array $arguments, bool $tolerateFailure = false): ?string
    {
        $command = ['git', '-C', $this->root, '-c', 'core.quotepath=false', '-c', 'diff.noprefix=false', '-c', 'diff.renames=false', '-c', 'core.pager=cat', ...$arguments];
        $errors = tmpfile();
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => $errors], $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('git could not be started.');
        }

        $output = (string) stream_get_contents($pipes[1], self::MAX_BYTES + 1);
        $oversized = strlen($output) > self::MAX_BYTES;
        if ($oversized) {
            proc_terminate($process);
        }
        fclose($pipes[1]);
        $status = proc_close($process);

        if ($oversized) {
            return null;
        }
        if ($status !== 0 && !$tolerateFailure) {
            rewind($errors);
            throw new \RuntimeException('git ' . $arguments[0] . ' failed: ' . trim(substr((string) stream_get_contents($errors), 0, 200)));
        }

        return $status === 0 ? $output : '';
    }
}

/** @param list<string> $argv */
function main(array $argv): int
{
    $options = getopt('', ['base:', 'head:', 'root:', 'allow:']);
    $root = (string) ($options['root'] ?? getcwd());
    $base = (string) ($options['base'] ?? '');
    if ($base === '') {
        fwrite(STDERR, "leak-guard: --base=<revision> is required.\n");

        return 2;
    }
    $allow = (string) ($options['allow'] ?? $root . '/scripts/ci/leak-guard-allow.json');

    try {
        $findings = (new Scanner($root, $allow))->scan($base, (string) ($options['head'] ?? 'HEAD'));
    } catch (\RuntimeException $exception) {
        fwrite(STDERR, 'leak-guard: ' . $exception->getMessage() . "\n");

        return 2;
    }

    foreach ($findings as $finding) {
        echo (isset($finding['commit']) ? $finding['commit'] . ' ' : '') . $finding['path'] . ($finding['line'] > 0 ? ':' . $finding['line'] : '') . '  ' . $finding['rule'] . (isset($finding['commit']) ? '  (in an earlier commit of this change)' : '') . "\n";
    }

    if ($findings === []) {
        echo "leak-guard: nothing that looks like a secret or personal data was added.\n";

        return 0;
    }

    echo 'leak-guard: ' . count($findings) . " finding(s). The matched text is not printed on purpose.\n"
        . "Remove the data and rotate anything that was real: a secret in an earlier commit is still in the history. A false alarm is allowed with a reasoned entry in scripts/ci/leak-guard-allow.json.\n";

    return 1;
}

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(main($_SERVER['argv']));
}
