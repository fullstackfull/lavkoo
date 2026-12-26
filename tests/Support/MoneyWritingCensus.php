<?php

namespace Tests\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Every place an amount is written without the shared writer (F-045).
 *
 * A place is named by its file and its own words, never by a line number, so nothing that is added above it makes the list false.
 */
final class MoneyWritingCensus
{
    /** What writes an amount with the decimals of its currency: the helpers of app/Utils/currency.php and the classes that end in them. */
    private const WRITERS = '/\b(?:setCurrencySymbol|webCurrencyConverter|(?:web)?[oO]rderMoney(?:Abbreviated)?|(?:web)?[wW]allet(?:Balance)?Money|productMoney|(?:account|rider)Money(?:OfEach)?|cartMoney|withdrawMoney'
        . '|amountWithCode|amountWithoutCode|amountForAFile|amountOfEach|loyaltyPointToLocalCurrency|getProductPriceByType|getPriceRangeWithDiscount|getProductPriceRange|getFormatCurrency|discountMoney)\('
        . '|CostFormat::(?:amount|figure|percent)\(|[sS]ettlementCurrency->format|->money_decimals\b|\$decimals\b|->(?:written|printed|figure|amountInABox)\(|\$inTheMoneyOfItsRow\(|\$prefill->amount\(/';

    private const MONEY = '/(?:^|_|(?<=[a-z]))(?:[pP]rices?|[aA]mounts?|[cC]ost|[sS]ub_?[tT]otal|[bB]alance|[pP]ayable|[eE]arnings?|[cC]ommission|[fF]ee|[cC]harge|[rR]evenue|[pP]ayout|[iI]ncome|[pP]rofit|[dD]ebit|[cC]redit|[cC]ashback|[sS]pent|[bB]udget|[tT]ake_home)(?:$|_(?!id|type|source|component|status|name|note|count|qty|rate|percent|date|method|bearer|code|text|key|reason|label|list|by|at|reference)|(?=[A-Z](?!ount|ate|d\b|ype|tatus|ercent|omponent|lass\b|ag\b|rapper)))/';

    private const LIBRARY = '#/(?:libs?|plugins?|vendor|node_modules|chart\.js|ckeditor[^/]*)/|\.min\.js$|/(?:apexcharts|croppie|jquery[^/]*|hs\.[^/]*|select-multiple-file|multiple_file_upload|bootstrap[^/]*|swiper[^/]*|leaflet[^/]*)\.js$#i';

    public function __construct(private readonly string $root)
    {
    }

    /** @return array<string, list<string>> the echoed expressions of the views that name an amount and call no writer */
    public function echoesWithoutAWriter(): array
    {
        $found = [];

        foreach ($this->filesOf(['resources/views', 'resources/themes', 'Modules'], '.blade.php') as $file => $source) {
            $source = preg_replace('/\{\{--.*?--\}\}/s', '', $source);
            preg_match_all('/\{\{(.*?)\}\}|\{!!(.*?)!!\}/s', $source, $echoes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($echoes as $echo) {
                $expression = trim(preg_replace('/\s+/', ' ', isset($echo[2]) ? $echo[2][0] : $echo[1][0]));

                if (!$this->isAFigureForAProgram($source, $echo[0][1]) && $this->namesAnAmount($expression) && !preg_match(self::WRITERS, $expression) && !$this->isWrittenByAClosureOfTheView($expression, $source)) {
                    $found[$file][] = $expression;
                }
            }
        }

        return $this->sorted($found);
    }

    /** @return array<string, list<string>> every number_format() whose decimals are a number typed into the code */
    public function fixedDecimals(): array
    {
        $found = [];

        foreach ($this->filesOf(['app', 'Modules', 'resources/views', 'resources/themes'], '.php') as $file => $source) {
            foreach ($this->callsOf('number_format', $source) as $call) {
                if (preg_match('/^(?:[a-z]+: *)?[1-9]$/', $call['arguments'][1] ?? '')) {
                    $found[$file][] = $call['text'];
                }
            }
        }

        return $this->sorted($found);
    }

    /** @return array<string, list<string>> every fixed count of decimals and every typed currency sign in a script of ours */
    public function scripts(): array
    {
        $found = [];
        $scripts = $this->filesOf(['public/assets/back-end/js', 'public/assets/new/back-end/js', 'public/assets/front-end', 'public/assets/lavkoo', 'public/assets/lavkoo-panels', 'public/js'], '.js')
            + $this->filesOf(['resources/views', 'resources/themes', 'Modules'], '.blade.php');

        foreach ($scripts as $file => $source) {
            if (preg_match(self::LIBRARY, '/' . $file)) {
                continue;
            }

            preg_match_all('/\.toFixed\((?:\d*)\)|[\'"]\$[\'"] *\+|currencySymbol \+ value\b/', $source, $matches);

            foreach ($matches[0] as $match) {
                $found[$file][] = $match;
            }
        }

        return $this->sorted($found);
    }

    private function namesAnAmount(string $expression): bool
    {
        $bare = preg_replace(["/\\btranslate\\((?:[^()]|\\([^()]*\\))*\\)/", "/\\b(?:route|url)\\((?:[^()]|\\([^()]*\\))*\\)/", "/(?:==|!=)=? *'[^']*'/"], '', $expression);

        if (preg_match('/^(?:route|url|isset|in_array|json_encode|dynamicAsset|theme_asset|count|empty)\(/', trim($bare)) || preg_match('/\? *\'[^\']*\' *: *\'[^\']*\'$/', $bare)) {
            return false;
        }

        preg_match_all("/(?:->|\\[['\"]|\\$)([A-Za-z_]+)(?![A-Za-z_]|\\(|\\??->|['\"]?\\]?\\[)/", $bare, $words);

        foreach ($words[1] as $word) {
            if (preg_match(self::MONEY, $word)) {
                return true;
            }
        }

        return false;
    }

    /** The value of a box, its bounds, or a data attribute: a script or a form reads it, nobody else does. A placeholder is read by a person. */
    private function isAFigureForAProgram(string $source, int $at): bool
    {
        $before = substr($source, max(0, $at - 200), min($at, 200));

        return preg_match('/(?:^|[\s"\'])(value|min|max|step|class|id|name|for|href|src|action|data-[\w-]+)=("|\')(?:(?!\2|>).|\?>|->)*$/s', $before) === 1;
    }

    /** `$money(...)` of a view that is itself a call of a writer. */
    private function isWrittenByAClosureOfTheView(string $expression, string $source): bool
    {
        if (!preg_match('/^\$(\w+)\(/', $expression, $name)) {
            return false;
        }

        return preg_match('/\$' . $name[1] . ' = (?:static )?(?:fn|function)\b.{0,900}/s', $source, $closure) === 1 && preg_match(self::WRITERS, $closure[0]) === 1;
    }

    /** @return list<array{text: string, arguments: list<string>}> */
    private function callsOf(string $function, string $source): array
    {
        $calls = [];
        $offset = 0;

        while (($start = strpos($source, $function . '(', $offset)) !== false) {
            $offset = $start + strlen($function) + 1;
            $depth = 0;
            $arguments = [''];

            for ($at = $offset; $at < strlen($source); $at++) {
                $character = $source[$at];

                if ($character === ')' && $depth === 0) {
                    $calls[] = ['text' => preg_replace('/\s+/', ' ', substr($source, $start, $at - $start + 1)), 'arguments' => array_map(trim(...), $arguments)];
                    break;
                }

                $depth += match ($character) {
                    '(', '[' => 1,
                    ')', ']' => -1,
                    default => 0,
                };

                if ($character === ',' && $depth === 0) {
                    $arguments[] = '';
                    continue;
                }

                $arguments[array_key_last($arguments)] .= $character;
            }
        }

        return $calls;
    }

    /**
     * @param list<string> $directories
     * @return array<string, string>
     */
    private function filesOf(array $directories, string $suffix): array
    {
        $files = [];

        foreach (array_filter($directories, fn (string $directory): bool => is_dir($this->root . '/' . $directory)) as $directory) {
            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root . '/' . $directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with($file->getFilename(), $suffix)) {
                    $files[substr($file->getPathname(), strlen($this->root) + 1)] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $files;
    }

    /**
     * @param array<string, list<string>> $found
     * @return array<string, list<string>>
     */
    private function sorted(array $found): array
    {
        ksort($found);

        return array_map(static function (array $places): array {
            sort($places);

            return $places;
        }, $found);
    }
}
