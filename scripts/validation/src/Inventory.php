<?php

namespace Lavkoo\Validation;

use RuntimeException;

/** Reads the three repositories, writes docs/final-validation/inventory, and says what the tree has and the inventory lacks. */
class Inventory
{
    public const FOLDER = 'docs/final-validation/inventory';

    public const SURFACES = ['website', 'admin', 'vendor', 'customer-app', 'seller-app', 'super-admin', 'theme-studio', 'delivery', 'platform'];

    public const APPS = ['customer-app' => 'lavkooapp', 'seller-app' => 'lavkooappseller'];

    /** What the panels, the theme and the messages hold for auctions has nothing behind it here. */
    private const NO_AUCTION = 'The Auction add-on is not in the repository';

    /** Controls that are drawn only once something from outside this repository is there. */
    private const WAITS_FOR = [
        '#generate_btn_wrapper|partials/ai-sidebar|\#aiAssistantModal#' => 'Drawn only after an account with a provider of artificial intelligence is set up',
        '#views/payment/(paytm|razor-pay|senang-pay)\.blade#' => 'A page that hands over to the payment provider: it needs an account there',
        '#copyLoginInfo|call-demo-alert|admin\.system-setup\.(environment-https-setup|install-passport|optimize-system)#' => 'Drawn only in the demonstration or development mode of the script, which the platform does not run in',
        '#addons/partials/|\#deleteThemeModal_#' => 'Drawn only when an add-on is uploaded; none is in the repository',
        '#admin-views/order/(_pay-later-card|pay-later-promises)\.blade#' => 'Needs a sandbox account with a provider of paying later',
        '#accounting/odoo/mapping\.blade#' => 'Needs an Odoo to read the chart of accounts from',
        '#fulfillment/partials/_(live-verification|invoice-round-trip)\.blade#' => 'Needs a sandbox account with the carrier',
    ];

    private const DRAWN_BY_NOTHING = 'An old template: nothing in the repository draws it';

    public function __construct(private readonly string $root)
    {
    }

    /** @return list<array<string, mixed>> what this repository holds, in the order it is written */
    public function ofThisRepository(): array
    {
        $tree = new Tree($this->root);

        $routes = (new Readers\Routes())->features();

        return $this->ordered(array_merge(
            $routes,
            $this->withoutWhatNothingDraws($tree, $this->inTheMarketsOfTheirRoutes(array_merge((new Readers\Menus($tree))->features(), (new Readers\Pages($tree))->features()), $routes)),
            (new Readers\Settings($tree))->features(),
            (new Readers\ThemeStudio())->features(),
            (new Readers\Background($tree))->features(),
            (new Readers\Integrations($tree))->features(),
            (new Readers\Access($tree))->features(),
            (new Readers\Requirements($tree))->features(),
        ));
    }

    /** @return list<array<string, mixed>> */
    public function ofAnApp(string $app, string $checkout): array
    {
        return $this->ordered((new Readers\Apps(new Tree(rtrim($checkout, '/')), $app))->features());
    }

    /** @param array<string, string> $checkouts app => its folder; an app left out keeps what is written of it */
    public function write(array $checkouts): void
    {
        foreach ($this->files($this->ofThisRepository()) as $file => $features) {
            $this->put($file, 'lavkoo', $features);
        }
        foreach ($checkouts as $app => $checkout) {
            $this->put(self::APPS[$app] . '.json', self::APPS[$app], $this->ofAnApp($app, $checkout));
        }
    }

    /** @return array<string, array<string, mixed>> every feature written down, by its id */
    public function read(): array
    {
        $features = [];
        foreach (glob($this->root . '/' . self::FOLDER . '/*.json') as $file) {
            $written = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            foreach ($written['features'] as $feature) {
                $features[$feature['id']] = $feature + ['repository' => $written['repository']];
            }
        }
        if ($features === []) {
            throw new RuntimeException('There is no inventory in ' . self::FOLDER . '; write it with `php scripts/validation/inventory.php build`.');
        }

        return $features;
    }

    /**
     * What stands in the tree and not in the inventory, and what is written down and stands nowhere any more.
     *
     * @param array<string, string> $checkouts
     * @return array{missing: list<string>, gone: list<string>}
     */
    public function differences(array $checkouts = []): array
    {
        $now = $this->ofThisRepository();
        $read = ['lavkoo' => true];
        foreach ($checkouts as $app => $checkout) {
            array_push($now, ...$this->ofAnApp($app, $checkout));
            $read[self::APPS[$app]] = true;
        }
        $now = array_column($now, null, 'id');
        $written = array_filter($this->read(), static fn (array $feature): bool => isset($read[$feature['repository']]));
        $said = static fn (array $feature): string => "{$feature['kind']}: {$feature['key']} ({$feature['source']})";

        return [
            'missing' => array_values(array_map($said, array_diff_key($now, $written))),
            'gone' => array_values(array_map($said, array_diff_key($written, $now))),
        ];
    }

    /**
     * @param list<array<string, mixed>> $features
     * @return array<string, list<array<string, mixed>>> the addresses and the controls of a large surface stand in files of their own, so a change reads as one
     */
    private function files(array $features): array
    {
        $files = [];
        foreach ($features as $feature) {
            $part = match ($feature['kind']) {
                'route' => 'routes',
                'menu', 'screen', 'form', 'filter', 'tab', 'button', 'export' => 'pages',
                'component-setting' => 'settings',
                'requirement' => null,
                default => 'more',
            };
            $files[$part === null ? 'requirements.json' : "{$feature['surface']}-{$part}.json"][] = $feature;
        }
        ksort($files);

        return $files;
    }

    /**
     * @param list<array<string, mixed>> $pages
     * @return list<array<string, mixed>>
     */
    private function withoutWhatNothingDraws(Tree $tree, array $pages): array
    {
        $old = Templates::nothingDraws($tree);

        return array_map(static fn (array $page): array => isset($old[preg_replace('/:\d+$/', '', $page['source'])]) ? $page + ['untestable' => self::DRAWN_BY_NOTHING] : $page, $pages);
    }

    /**
     * A page, what stands on it and the entry that opens it belong to the markets of the address that serves them.
     *
     * @param list<array<string, mixed>> $pages
     * @param list<array<string, mixed>> $routes
     * @return list<array<string, mixed>>
     */
    private function inTheMarketsOfTheirRoutes(array $pages, array $routes): array
    {
        $ofRoute = array_column($routes, 'market', 'name') + array_column(array_map(static fn (array $route): array => ['uri' => explode(' ', $route['key'], 2)[1], 'market' => $route['market']], $routes), 'market', 'uri');
        $ofFile = [];
        foreach ($pages as $page) {
            foreach ($page['addresses'] ?? [] as $address) {
                $ofFile[$page['source']] = $ofFile[$page['source']] ?? $ofRoute[$address] ?? null;
            }
        }

        return array_map(static fn (array $page): array => array_replace($page, ['market' => $ofRoute[$page['opens'] ?? ''] ?? $ofFile[$page['source']] ?? $page['market']]), $pages);
    }

    /** @param list<array<string, mixed>> $features */
    private function put(string $file, string $repository, array $features): void
    {
        $lines = array_map(static fn (array $feature): string => json_encode($feature, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $features);
        $path = $this->root . '/' . self::FOLDER . '/' . $file;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, '{"repository":"' . $repository . "\",\"features\":[\n" . implode(",\n", $lines) . "\n]}\n");
    }

    /**
     * @param list<array<string, mixed>> $features
     * @return list<array<string, mixed>>
     */
    private function ordered(array $features): array
    {
        $byId = [];
        foreach ($features as $feature) {
            $known = $byId[$feature['id']] ?? null;
            if ($known !== null && $known['key'] !== $feature['key']) {
                throw new RuntimeException("Two features share the id {$feature['id']}: {$known['key']} and {$feature['key']}.");
            }
            if (stripos($feature['key'], 'auction') !== false && !isset($feature['untestable']) && $feature['kind'] !== 'requirement') {
                $feature['untestable'] = self::NO_AUCTION;
            }
            foreach (in_array($feature['kind'], ['form', 'button', 'filter', 'export', 'tab'], true) && !isset($feature['untestable']) ? self::WAITS_FOR : [] as $which => $what) {
                if (preg_match($which, $feature['key']) === 1) {
                    $feature['untestable'] = $what;
                }
            }
            $byId[$feature['id']] ??= $feature;
        }
        $kinds = array_flip(array_keys(Feature::KINDS));
        $features = array_values($byId);
        usort($features, static fn (array $a, array $b): int => [$a['surface'], $kinds[$a['kind']], $a['key']] <=> [$b['surface'], $kinds[$b['kind']], $b['key']]);

        return $features;
    }
}
