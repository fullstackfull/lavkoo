<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * No code derives a market or a company from a seller or a shop (D1-04).
 *
 * DECISIONS.md's foundation rule for this whole axis is "do not repurpose shop_id or seller_id for a country storefront". Nine concepts --
 * country, storefront, legal entity, seller, shop, warehouse, fulfillment account, channel account, customer -- are separate keys, and
 * `seller_id`, `seller_is` and `shop_id` keep the meaning the single-market platform gave them: which VENDOR, not which market.
 *
 * The rule matters because the shortcut is so nearly right. The in-house shop is seller 1 and sells in Saudi Arabia, so for as long as
 * there is one market "the seller's country" and "the order's market" are the same answer, and code that takes the first works perfectly
 * until the second market opens. Then a Kuwaiti order placed with a Saudi-registered vendor reports itself as Saudi, and every figure
 * derived from it -- the currency it is charged in, the company that invoices it, the market its ledger lines land in, the tax it carries
 * -- is wrong in a way no test of a single market can see.
 *
 * D1-04's card asked for this guard by name in its own `(5) What remains`: "a guard test that fails when GCC code derives a storefront or
 * company from seller_id or shop_id", and its `(7) Tests` line recorded `none`.
 *
 * ## What it reads, and why it is not vacuous
 *
 * Source, not a database, over `app/`, `Modules/` and `routes/`. The scan is self-scoping: a market key cannot be WRITTEN without being
 * NAMED, so every file that could break the rule is a file that names `storefront_country` or `legal_entity_id`, and the legacy code that
 * mentions neither cannot break it. Comments are stripped first -- the two lines in the tree that name a market key and a seller key
 * together are both docblocks listing the keys of an array side by side, which is documentation, not derivation.
 *
 * Four shapes, each bounded so that a statement naming both keys for honest reasons is not a finding:
 *
 *   1. ASSIGNMENT -- `$order->storefront_country = $order->seller_id;`
 *   2. ARRAY OR NAMED-ARGUMENT PAIR -- `['storefront_country' => $seller->shop_id]`, bounded at the next `,`, `;` or `]` so that a
 *      sibling pair in the same literal (`['storefront_country' => $c, 'seller_id' => $s]`, which is correct and common) is not read as
 *      one deriving the other;
 *   3. QUERY -- `where('storefront_country', $order->seller_id)`, bounded at the next `,` or `)`;
 *   4. A METHOD WHOSE NAME SAYS MARKET and whose body returns a seller key -- the derivation moved one call away, which is how it would
 *      actually be written: `private function countryOf(Order $order): string { return $order->seller_id; }`.
 *
 * All four are asserted to find nothing. The fifth test is what stops that from passing by proving nothing: each shape is planted in a
 * string here and the scanner is run over it, so a scan that silently stopped matching would fail even while the tree stayed clean.
 */
class NoMarketKeyIsDerivedFromASellerKeyTest extends TestCase
{
    /** The keys that say which MARKET or which COMPANY a row belongs to. */
    private const MARKET_KEYS = ['storefront_country', 'legal_entity_id'];

    /** The keys that say which VENDOR, and that must never answer the question above. */
    private const SELLER_KEYS = ['seller_id', 'seller_is', 'shop_id'];

    /** Words in a method's name that say it answers "which market" or "which company". */
    private const NAMES_THAT_SAY_MARKET = 'country|market|storefront|entity|company';

    private const DIRECTORIES = ['app', 'Modules', 'routes'];

    public function test_no_assignment_puts_a_seller_key_into_a_market_key(): void
    {
        $this->assertSame([], $this->findingsOf('assignment'), $this->explain('An assignment derives a market or company key from a seller key'));
    }

    public function test_no_array_or_named_argument_pair_gives_a_market_key_a_seller_value(): void
    {
        $this->assertSame([], $this->findingsOf('pair'), $this->explain('An array or named-argument pair gives a market or company key a seller value'));
    }

    public function test_no_query_compares_a_market_key_to_a_seller_key(): void
    {
        $this->assertSame([], $this->findingsOf('query'), $this->explain('A query compares a market or company key to a seller key'));
    }

    public function test_no_method_named_for_a_market_returns_a_seller_key(): void
    {
        $this->assertSame([], $this->findingsOf('method'), $this->explain('A method whose name says market or company returns a seller key'));
    }

    /**
     * The scanner finds each shape it claims to find.
     *
     * Without this the four tests above would pass on an empty tree, on a typo in a key name, or on a regex that stopped matching -- and
     * they would keep passing for as long as nobody broke the rule, which is exactly when a guard is supposed to be watching.
     */
    public function test_the_scan_finds_each_shape_it_claims_to_find(): void
    {
        $planted = [
            'assignment' => '<?php $order->storefront_country = $order->seller_id;',
            'pair' => "<?php Order::create(['storefront_country' => \$seller->shop_id, 'paid' => 1]);",
            'query' => "<?php Order::where('legal_entity_id', \$order->seller_id)->get();",
            'method' => '<?php class A { private function countryOf($order): string { return $order->seller_id; } }',
        ];

        foreach ($planted as $shape => $source) {
            $this->assertNotSame([], $this->scan($source, 'planted.php', $shape), "the {$shape} scan no longer finds a {$shape}");

            foreach (array_keys($planted) as $other) {
                if ($other !== $shape) {
                    $this->assertSame([], $this->scan($source, 'planted.php', $other), "the {$other} scan reports a {$shape} as well, so a finding would not say which rule was broken");
                }
            }
        }

        $honest = [
            // The pair bound: two sibling keys in one literal, which is how an order is written and must not be a finding.
            "<?php Order::create(['storefront_country' => \$market, 'seller_id' => \$seller->id]);",
            // The other direction: a seller row given the market it was registered in is a seller decision, not a market derivation.
            '<?php $seller->country_code = $market;',
            // A docblock naming both, which is the only shape the tree actually holds today.
            '<?php /** @return array{seller_id: int, legal_entity_id: ?int} */ function f() {}',
        ];

        foreach ($honest as $source) {
            foreach (array_keys($planted) as $shape) {
                $this->assertSame([], $this->scan($source, 'honest.php', $shape), "the {$shape} scan reports an honest statement: " . $source);
            }
        }
    }

    /** @return list<string> every finding of one shape across the tree, as `path:line  statement` */
    private function findingsOf(string $shape): array
    {
        $findings = [];
        foreach ($this->files() as $file) {
            $findings = [...$findings, ...$this->scan((string) file_get_contents($file), $this->relative($file), $shape)];
        }

        return $findings;
    }

    /**
     * @return list<string> the findings of one shape in one source
     */
    private function scan(string $source, string $path, string $shape): array
    {
        $market = implode('|', self::MARKET_KEYS);
        $seller = implode('|', self::SELLER_KEYS);

        $pattern = match ($shape) {
            // `$x->storefront_country = ...seller_id...` or `$x['storefront_country'] = ...`. The `=` must not be a `=>`, or every
            // array pair would be reported as an assignment too and a finding would not say which rule was broken.
            'assignment' => '/(?:->(?:' . $market . ')|\[\s*[\'"](?:' . $market . ')[\'"]\s*\])\s*=(?!>)\s*[^;]*?\b(?:' . $seller . ')\b/',
            // `'storefront_country' => ...seller_id...`, bounded so a sibling pair cannot leak in
            'pair' => '/[\'"](?:' . $market . ')[\'"]\s*=>\s*[^,;\]]*?\b(?:' . $seller . ')\b/',
            // `where('storefront_country', ...seller_id...)`, bounded at the argument
            'query' => '/[\'"](?:' . $market . ')[\'"]\s*,\s*[^,;)]*?\b(?:' . $seller . ')\b/',
            // a method whose name says market, returning a seller key
            'method' => '/function\s+\w*(?:' . self::NAMES_THAT_SAY_MARKET . ')\w*\s*\([^{;]*\{[^}]*?return[^;}]*?\b(?:' . $seller . ')\b/i',
            default => throw new \InvalidArgumentException("no such shape: {$shape}"),
        };

        $stripped = $this->withoutComments($source);
        if (preg_match_all($pattern, $stripped, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return [];
        }

        $findings = [];
        foreach ($matches[0] as [$text, $offset]) {
            $line = substr_count(substr($stripped, 0, $offset), "\n") + 1;
            $findings[] = $path . ':' . $line . '  ' . trim(preg_replace('/\s+/', ' ', $text) ?? '');
        }

        return $findings;
    }

    /**
     * Comments removed, newlines kept, so that a reported line number is the line of the file.
     *
     * `token_get_all` rather than a regex: a `//` inside a string literal is not a comment, and a key name inside a docblock is not code.
     * Both appear in this tree -- the only two lines that name a market key and a seller key together are `@param` and `@return` lines.
     */
    private function withoutComments(string $source): string
    {
        $out = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $out .= str_repeat("\n", substr_count($token[1], "\n"));
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }

    /** @return list<string> every PHP file of the application's own code that names a market key */
    private function files(): array
    {
        $files = [];
        foreach (self::DIRECTORIES as $directory) {
            $path = $this->root() . '/' . $directory;
            if (!is_dir($path)) {
                continue;
            }

            /** @var iterable<\SplFileInfo> $iterator */
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $entry) {
                if ($entry->isFile() && $entry->getExtension() === 'php') {
                    $files[] = $entry->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }

    private function relative(string $file): string
    {
        return str_replace($this->root() . '/', '', $file);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private function explain(string $what): string
    {
        return $what . ", which DECISIONS.md's foundation rule forbids: `seller_id`, `seller_is` and `shop_id` say which VENDOR, never "
            . "which market or which company. The market a row belongs to comes from the row's own `storefront_country` (stamped at "
            . 'placement for an order, a column of its own for a product) and the company from `legal_entity_id`. While one market sells, '
            . 'the seller\'s country and the order\'s market are the same answer and the shortcut looks right; it is wrong the day a '
            . 'Saudi-registered vendor sells into Kuwait.';
    }
}
