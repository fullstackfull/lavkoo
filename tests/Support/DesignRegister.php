<?php

namespace Tests\Support;

/**
 * Every page, window, paper and letter a person can see, and whether it was composed anew.
 *
 * A row belongs to a template nobody includes, together with everything it includes, as in {@see PageInventory}: a page of a
 * panel or of the shop, an answer a script puts into one, a printed paper, a letter. What a page holds and how much of the old
 * look it still wears is read from its templates; what was composed there is said by whoever composed and looked at it.
 */
final class DesignRegister
{
    public const FOLDER = 'docs/design-system/register';

    /** Still as it was, composed anew, or nothing to compose because it only hands on data (which the row explains). */
    public const WAITS = 'waits';
    public const COMPOSED = 'composed';
    public const APART = 'apart';

    /** What only the look of the old template wears. The parts of the design system stand in components and are not read. */
    public const MARKS = [
        'card' => '/class="[^"]*(?<![\w-])card(?![\w-])[^"]*"/',
        'tabs' => '/(?<![\w-])nav--tab(?![\w-])/',
        'icon' => '/(?<![\w-])(?:tio-[a-z]|fi fi-)/',
        'table' => '/class="[^"]*(?<![\w-])table(?![\w-])[^"]*"/',
        'badge' => '/(?<![\w.-])badge(?:-soft|[ "])/',
        'ground' => '/(?<![\w-])(?:bg-section|bg-light|bg-white|bg-body|bg-soft[\w-]*)(?![\w-])/',
        'title' => '/(?<![\w.-])(?:title-color|page-title|page-header)(?![\w-])/',
        'style' => '/\sstyle="(?!\s*--)/',
    ];

    private const FOLDERS = [
        'resources/views/admin-views', 'resources/views/vendor-views', 'resources/views/seller-views', 'resources/views/layouts',
        'resources/views/components', 'resources/views/partials', 'resources/views/system-partials', 'resources/views/file-exports',
        'resources/views/theme-sections', 'resources/views/web-views', 'resources/views/email-templates', 'resources/views/errors',
        'resources/views/installation', 'resources/views/update', 'resources/views/payment', 'resources/views/payment-methods',
        'resources/themes/default', 'Modules/AI/resources/views', 'Modules/Blog/resources/views', 'Modules/TaxModule/resources/views',
    ];

    private function __construct(private readonly string $root, private readonly array $inventory)
    {
    }

    public static function of(string $root): self
    {
        return new self(rtrim($root, '/'), PageInventory::of(root: $root, folders: self::FOLDERS));
    }

    /** @return list<string> every template of the register */
    public function pages(): array
    {
        return array_values(array_filter(
            PageInventory::pages($this->inventory),
            static fn (string $file): bool => !str_starts_with($file, 'resources/views/components/'),
        ));
    }

    /** @return array{0: string, 1: string} the product a page belongs to and its family there */
    public static function placeOf(string $page): array
    {
        $within = static fn (string $folder): string => strtolower(strtok(substr($page, strlen($folder)), '/')) ?: 'pages';
        // A file called auth.json is kept out of the repository by .gitignore, as the one Composer keeps its passwords in.
        $family = static fn (string $name): string => match (true) { str_ends_with($name, '.blade.php') => 'pages', $name === 'auth' => 'doors', default => $name };

        return match (true) {
            (bool) preg_match('#^Modules/(\w+)/resources/views/admin-views/#', $page, $module) => ['platform', strtolower($module[1])],
            (bool) preg_match('#^Modules/(\w+)/#', $page, $module) => ['website', strtolower($module[1])],
            str_starts_with($page, 'resources/views/admin-views/') => ['platform', $family($within('resources/views/admin-views/'))],
            str_starts_with($page, 'resources/views/vendor-views/') => ['vendor', $family($within('resources/views/vendor-views/'))],
            str_starts_with($page, 'resources/views/seller-views/') => ['vendor', 'seller-center'],
            (bool) preg_match('#^resources/views/layouts/(vendor|seller)/#', $page) => ['vendor', 'frame'],
            str_starts_with($page, 'resources/views/layouts/front-end/') => ['website', 'frame'],
            str_starts_with($page, 'resources/views/layouts/') => ['platform', 'frame'],
            str_starts_with($page, 'resources/views/email-templates/') => ['papers', 'letters'],
            str_starts_with($page, 'resources/views/file-exports/') => ['papers', 'sheets'],
            (bool) preg_match('#^resources/views/(installation|update)/#', $page) => ['platform', 'installation'],
            str_starts_with($page, 'resources/themes/default/web-views/') => ['website', $family($within('resources/themes/default/web-views/'))],
            str_starts_with($page, 'resources/themes/default/') => ['website', 'pieces'],
            default => ['website', $family($within('resources/views/'))],
        };
    }

    public function kindOf(string $page): string
    {
        $text = $this->textOf($page);

        return match (true) {
            str_contains($page, '/email-templates/') => 'letter',
            str_contains($page, '/file-exports/') => 'sheet',
            str_contains($page, '/layouts/') => 'frame',
            (bool) preg_match('/invoice|print|pdf|barcode/i', basename($page)) => 'paper',
            (bool) preg_match('/@extends\(|<html|<x-(?:letter|paper)/', $text) => 'page',
            (bool) preg_match('/class="[^"]*(?:modal|offcanvas)/', $text) => 'window',
            default => 'answer',
        };
    }

    /** @return array<string, int|list<string>> what a person finds on it: its windows and forms by name, its tables, fields, filters and uploads counted */
    public function holds(string $page): array
    {
        $text = implode("\n", array_map($this->textOf(...), $this->templatesOf($page)));
        preg_match_all('/<div\b[^>]*class="[^"]*(?<![\w-])(?:modal fade|modal|offcanvas(?:-sidebar)?|k-drawer)(?![\w-])[^"]*"[^>]*>/', $text, $windows);
        preg_match_all('/<x-k\.(?:dialog|drawer|step-up|second-approver)\b[^>]*?\bid="([^"]+)"/s', $text, $dialogs);
        $names = array_map(static fn (string $tag): string => preg_match('/\bid="([^"]+)"/', $tag, $id) ? $id[1] : 'without a name', $windows[0]);
        preg_match_all('/<form\b(?:[^>"]|"[^"]*")*>/s', $text, $forms);
        $sends = array_map(static fn (string $tag): string => preg_match('/route\(\s*(?:name:\s*)?[\'"]([\w.\-]+)/', $tag, $route) ? $route[1] : (preg_match('/\bid="([^"{]+)"/', $tag, $id) ? '#' . $id[1] : 'to its own address'), $forms[0]);
        $unique = static function (array $all): array { $all = array_values(array_unique($all)); sort($all); return $all; };

        return [
            'windows' => $unique([...$names, ...$dialogs[1]]),
            'forms' => $unique($sends),
            'tables' => preg_match_all('/<table\b/', $text),
            'fields' => preg_match_all('/<(?:select|textarea)\b|<input\b(?![^>]*type="(?:hidden|submit|button|file)")/', $text),
            'uploads' => preg_match_all('/type="file"/', $text),
        ];
    }

    /** @return array<string, int> how often it wears each mark of the old look */
    public function marks(string $page): array
    {
        $marks = array_fill_keys(array_keys(self::MARKS), 0);
        foreach ($this->templatesOf($page) as $file) {
            foreach (self::MARKS as $name => $mark) {
                $marks[$name] += preg_match_all($mark, $this->textOf($file));
            }
        }

        return array_filter($marks);
    }

    /** @return list<string> the page and what it includes, without the parts of the design system and the frame around it */
    public function templatesOf(string $page): array
    {
        $seen = [];
        $open = [$page];
        while (($file = array_pop($open)) !== null) {
            $isShared = $file !== $page && preg_match('#^resources/views/(?:components|layouts)/#', $file);
            if (!isset($seen[$file]) && !$isShared) {
                $seen[$file] = true;
                array_push($open, ...($this->inventory[$file]['in'] ?? []));
            }
        }

        return array_keys($seen);
    }

    /** @return array<string, array<string, mixed>> the rows as they are written down, by page */
    public function rows(): array
    {
        $rows = [];
        foreach (glob($this->root . '/' . self::FOLDER . '/*/*.json') ?: [] as $file) {
            $rows += json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        }

        return $rows;
    }

    /** @param array<string, array<string, mixed>> $rows */
    public function write(array $rows): void
    {
        $files = [];
        ksort($rows);
        foreach ($rows as $page => $row) {
            [$product, $family] = self::placeOf($page);
            $files["$product/$family"][$page] = $row;
        }
        $folder = $this->root . '/' . self::FOLDER;
        foreach (glob("$folder/*/*.json") ?: [] as $file) {
            $name = substr($file, strlen($folder) + 1, -5);
            if (!isset($files[$name])) {
                unlink($file);
            }
        }
        foreach ($files as $name => $held) {
            if (!is_dir(dirname("$folder/$name"))) {
                mkdir(dirname("$folder/$name"), 0755, true);
            }
            file_put_contents("$folder/$name.json", json_encode($held, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
        }
    }

    private function textOf(string $file): string
    {
        static $texts = [];

        return $texts[$this->root . $file] ??= (string) preg_replace(['/\{\{--.*?--\}\}/s', '/<!--(?!\[if).*?-->/s'], '', (string) file_get_contents($this->root . '/' . $file));
    }
}
