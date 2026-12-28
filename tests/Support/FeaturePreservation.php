<?php

namespace Tests\Support;

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use ReflectionMethod;

/**
 * The baseline of what the pages could do before the redesign, and the matrix people read made from it.
 *
 * Written by `php tests/Support/write-feature-preservation.php`; held to by
 * {@see \Tests\Unit\Architecture\TheRedesignLosesNoFunctionTest}.
 */
final class FeaturePreservation
{
    public const PAGES = 'tests/Fixtures/feature-preservation/pages.json';

    public const ROUTES = 'tests/Fixtures/feature-preservation/routes.txt';

    public const MATRIX = 'docs/theme-v2/FEATURE_PRESERVATION.md';

    /** The commit of `main` the baseline of the pages was read at. */
    public const READ_AT = 'd35f843a0';

    /**
     * Where a function went, for the pages that were moved or rebuilt: the template, and what a person looking for it is told.
     *
     * A page that is not here is where it was, at its own address, and wears the shared components of the new design.
     *
     * @var array<string, string>
     */
    public const PLACES = [
        'resources/views/seller-views/audit/index.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/automation/builder.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/automation/history.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/automation/index.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/automation/preview.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/control-tower.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/foundation.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/help.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/home.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/inventory/index.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/inventory/movements.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/issues/index.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/issues/show.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/opportunities/index.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/orders/index.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/orders/show.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/permission-denied.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/seller-views/products/index.blade.php' => 'same address, same places on the page; the frame, type and colours of the other panels',
        'resources/views/admin-views/product/update/index.blade.php' => 'same address; an index of the parts of the form beside it, save always in reach',
        'resources/views/vendor-views/product/add-new.blade.php' => 'same address; an index of the parts of the form beside it, save always in reach',
        'resources/views/vendor-views/product/edit.blade.php' => 'same address; an index of the parts of the form beside it, save always in reach',
        'resources/views/admin-views/system/dashboard.blade.php' => 'same address; figures of the day and the list of what waits first, then money, charts and the leaders, each with its link',
        'resources/views/vendor-views/dashboard/index.blade.php' => 'same address; figures of the day and the list of what waits first, then the wallet, charts and the leaders',
        'resources/views/admin-views/order/list.blade.php' => 'same address; the stages stand as one road over the list, the filters open beside it, export in the title',
        'resources/views/vendor-views/order/list.blade.php' => 'same address; the stages stand as one road over the list, export over the table',
        'resources/views/admin-views/order/order-details.blade.php' => 'same address; the stages of the order under the title, the goods and sums in the wide column, status, people and delivery in the narrow one',
        'resources/views/vendor-views/order/order-details.blade.php' => 'same address; the stages of the order under the title, the goods and sums in the wide column, status, people and delivery in the narrow one',
        'resources/views/admin-views/pos/index.blade.php' => 'same address; goods on one side, the bill always in sight on the other; the filters open from their button',
        'resources/views/vendor-views/pos/index.blade.php' => 'same address; goods on one side, the bill always in sight on the other',
        'resources/views/admin-views/product/add/index.blade.php' => 'same address; an index of the parts of the form beside it, save always in reach',
        'resources/views/admin-views/customer/list.blade.php' => 'same address; the questions put to the list stand in one line above it',
        'resources/views/admin-views/business-settings/website-info.blade.php' => 'same address; the door of the shop at the head, open or shut, the questions of the form one under the other, and beside them the shop front that follows every key',
        'resources/views/admin-views/business-settings/website-setup.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/business-settings/product-settings.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/business-settings/invoice-settings/index.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/business-settings/priority-setup/index.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/customer/customer-settings.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/report/order-index.blade.php' => 'same address; the question in one line, the figures beside the chart, the table below',
        'resources/views/admin-views/report/admin-earning.blade.php' => 'same address; the question in one line, the figures beside the chart, the table below',
        'resources/views/admin-views/transaction/order-list.blade.php' => 'same address; the question in one line, the figures beside the chart, the table below',
        'resources/views/vendor-views/report/order-report.blade.php' => 'same address; the question in one line, the figures beside the chart, the table below',
        'resources/views/vendor-views/transaction/order-list.blade.php' => 'same address; the question in one line, the figures beside the chart, the table below',
        'resources/views/admin-views/auth/login.blade.php' => 'same address; one page of entry shared by both panels',
        'resources/views/vendor-views/auth/login.blade.php' => 'same address; one page of entry shared by both panels',
        'resources/views/vendor-views/auth/staff-login.blade.php' => 'same address; one page of entry shared by both panels',
        'resources/views/vendor-views/auth/forgot-password/index.blade.php' => 'same address; one page of entry shared by both panels',
        'resources/views/vendor-views/auth/forgot-password/verify-otp-view.blade.php' => 'same address; one page of entry shared by both panels',
        'resources/views/vendor-views/auth/forgot-password/reset-password-view.blade.php' => 'same address; one page of entry shared by both panels',
        'resources/views/admin-views/attribute/option-values.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/attribute/view.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/business-settings/vendor-registration-setting/add-reason.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/business-settings/vendor-registration-setting/faq.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/chatting/index.blade.php' => 'same address; the people on one side, the conversation on the other, the field to write in at its foot',
        'resources/views/admin-views/coupon/add-new.blade.php' => 'same address; the wallet of tickets over the list, its figures are the filter; a new coupon unfolds on the same page beside the ticket the customer will hold',
        'resources/views/admin-views/coupon/edit.blade.php' => 'same address; the same four questions as a new coupon, beside the ticket the customer holds',
        'resources/views/admin-views/custom-role/create.blade.php' => 'same address; the rights in rows by what they belong to',
        'resources/views/admin-views/custom-role/edit.blade.php' => 'same address; the rights in rows by what they belong to',
        'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/deal/day-index.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/delivery-man/earning-statement/overview.blade.php' => 'same address; the balance leads, the other sums beside it',
        'resources/views/admin-views/delivery-man/edit.blade.php' => 'same address; the person in the wide card, the account and the save button in a card beside it',
        'resources/views/admin-views/delivery-man/emergency-contact.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/delivery-man/index.blade.php' => 'same address; the person in the wide card, the account and the save button in a card beside it',
        'resources/views/admin-views/employee/add-new.blade.php' => 'same address; the person in the wide card, the account and the save button in a card beside it',
        'resources/views/admin-views/employee/edit.blade.php' => 'same address; the person in the wide card, the account and the save button in a card beside it',
        'resources/views/admin-views/marketplace/batches.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/brand-registry.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/commission-rules.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/exchange-rates.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/fulfillments.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/inventory-adjustments.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/payment-routing.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/returns.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/seller-verification.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/shipping-zones.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/sla.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/suppliers.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/marketplace/warehouses.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/notification/index.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/pages-and-media/help-topics/list.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/pages-and-media/social-media/index.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/seo-settings/redirects.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/seo-settings/templates.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/shipping/cross-border-pairs.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/support-ticket/singleView.blade.php' => 'same address; the subject in the title, the conversation under it, the answer at its foot',
        'resources/views/admin-views/support-ticket/view.blade.php' => 'same address; one line to a ticket: who, what about, its state and the way in',
        'resources/views/admin-views/system-setup/apps-settings.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/system-setup/currency/view.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/system-setup/language/index.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/system-setup/login-settings/customer-login-setup.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/theme-features/most-demanded/view.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/admin-views/third-party/analytics/index.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/third-party/delivery-syria-index.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/vendor/add-new-vendor.blade.php' => 'same address; an index of the parts of the form beside it',
        'resources/views/admin-views/vendor/view.blade.php' => 'same address; the balance leads, the other sums beside it',
        'resources/views/vendor-views/chatting/index.blade.php' => 'same address; the people on one side, the conversation on the other, the field to write in at its foot',
        'resources/views/vendor-views/coupon/index.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/vendor-views/delivery-man/emergency-contact/index.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/vendor-views/delivery-man/index.blade.php' => 'same address; the person in the wide card, the account and the save button in a card beside it',
        'resources/views/vendor-views/delivery-man/update-view.blade.php' => 'same address; the person in the wide card, the account and the save button in a card beside it',
        'resources/views/vendor-views/delivery-man/wallet/cash-collect.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/vendor-views/delivery-man/wallet/index.blade.php' => 'same address; the balance leads, the other sums beside it',
        'resources/views/vendor-views/marketplace/seller-verification.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/vendor-views/marketplace/staff.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/vendor-views/shipping-method/index.blade.php' => 'same address; what is made or asked for stands beside the list of what is there',
        'resources/views/vendor-views/withdraw/index.blade.php' => 'same address; the balance leads, the other sums beside it',
    ];

    /** @return array<string, array{in: list<string>, has: list<string>}> */
    public static function pagesBefore(): array
    {
        return json_decode((string) file_get_contents(base_path(self::PAGES)), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    public static function routesBefore(): array
    {
        return array_values(array_filter(explode("\n", str_replace("\r", '', (string) file_get_contents(base_path(self::ROUTES))))));
    }

    /** @param array<string, array{in: list<string>, has: list<string>}> $inventory one template to a line, so that a diff of the file reads */
    public static function encode(array $inventory): string
    {
        $lines = [];
        foreach ($inventory as $file => $page) {
            $lines[] = json_encode($file, JSON_UNESCAPED_SLASHES) . ': ' . json_encode($page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        return "{\n" . implode(",\n", $lines) . "\n}\n";
    }

    /** @param array<string, array{in: list<string>, has: list<string>}> $before */
    public static function matrix(array $before): string
    {
        $drawnBy = self::routesOfTheTemplates();
        $tests = self::textOfTheTests();
        $areas = [];
        $counts = [];
        foreach (PageInventory::pages($before) as $page) {
            $area = self::areaOf($page);
            $holds = PageInventory::holds($before, $page);
            $counts[$area] = [($counts[$area][0] ?? 0) + 1, ($counts[$area][1] ?? 0) + count($holds)];
            $areas[$area][] = self::row($page, $holds, $drawnBy[$page] ?? [], $tests);
        }

        $text = self::introduction() . "| Part | Pages | Things held on to |\n|---|---:|---:|\n";
        foreach (self::HEADINGS as $area => $heading) {
            $text .= "| $heading | {$counts[$area][0]} | {$counts[$area][1]} |\n";
        }
        foreach (self::HEADINGS as $area => $heading) {
            $text .= "\n## $heading\n\n| Function | Page | Address | Permission | What it can do | Place after the redesign | Test |\n|---|---|---|---|---|---|---|\n"
                . implode('', $areas[$area]);
        }

        return $text;
    }

    private const HEADINGS = [
        'admin' => 'Administration panel', 'vendor' => 'Seller panel', 'seller' => 'Seller Center', 'layout' => 'Shells, menus and windows shared by the pages', 'shop' => 'Shop',
        'module' => 'Modules', 'component' => 'Components', 'partial' => 'Shared parts', 'export' => 'Exported files',
    ];

    private static function introduction(): string
    {
        $at = self::READ_AT;

        return <<<TEXT
        # Feature Preservation Matrix

        What every page of the panels and the shop could do before the redesign, where it is after it, and what proves it. Written by
        `php tests/Support/write-feature-preservation.php`; do not edit by hand.

        **Baseline:** the templates of `main` at `$at`, before the first change; the routes and their guards at `bd2817f77`, and every route of `main` by `SaudiRouteSurfaceTest`. **Guard:** `TheRedesignLosesNoFunctionTest` compares the tree
        with that baseline on every run and names each route link, form, field, file box, window, script hook, permission, setting or condition a page no longer holds,
        and each route that is gone or changed its guard. It is called "the guard" in the last column; a page has further tests of its own where one is named.

        **How it reads.** A page is a template nothing else includes, with everything it includes, so a control that moves between the parts of a page is not a loss.
        It reads the templates and not a running page: a control drawn by a script or from PHP is not seen, and neither is whether a button works.
        The full list of what each page holds is `tests/Fixtures/feature-preservation/pages.json`.

        **What it found (2026-12-25).** The baseline was first read on the branch, after an earlier step had taken controls out of the screens of the themes. Read again
        from `main`, it named them, and these are back: the shop and the description of a new theme, the search among the themes, the button in the studio that shows a
        theme to customers, and the ready-made themes in the App Builder. What is still declared gone has its reason and its new place in the guard.

        TEXT;
    }

    /**
     * @param list<string> $holds
     * @param list<RegisteredRoute> $routes
     * @param array<string, string> $tests
     */
    private static function row(string $page, array $holds, array $routes, array $tests): string
    {
        $of = static fn (string $kind): array => array_values(array_map(
            static fn (string $thing): string => substr($thing, strlen($kind) + 1),
            array_filter($holds, static fn (string $thing): bool => str_starts_with($thing, $kind . ' ')),
        ));
        $links = $of('route');
        $files = array_values(array_filter($links, static fn (string $name): bool => (bool) preg_match('/export|print|invoice|import|download|pdf/', $name)));
        $can = array_filter([
            self::few('sends', array_values(array_filter($of('form'), static fn (string $form): bool => !str_starts_with($form, 'GET')))),
            self::few('files', $files),
            count($of('field')) ? count($of('field')) . ' fields' : '',
            count($links) ? count($links) . ' links' : '',
            count($of('opens')) ? count($of('opens')) . ' windows' : '',
        ]);

        $address = array_map(static fn (RegisteredRoute $route): string => '`' . $route->uri() . '`', $routes);
        $guards = [];
        foreach ($routes as $route) {
            foreach ((array) $route->middleware() as $guard) {
                if (is_string($guard) && preg_match('/^(module|storefront\.permission|seller_staff_access|vendor\.till|customer|second_approver|admin_step_up)/', $guard)) {
                    $guards['`' . $guard . '`'] = true;
                }
            }
        }
        foreach ($of('permission') as $permission) {
            $guards['shows by `' . $permission . '`'] = true;
        }

        $names = array_values(array_filter(array_map(static fn (RegisteredRoute $route): ?string => $route->getName(), $routes)));
        $view = str_replace(['resources/views/', 'resources/themes/default/', '.blade.php', '/'], ['', '', '', '.'], $page);
        $proofs = [];
        foreach ($tests as $test => $body) {
            foreach ([...$names, $view] as $name) {
                if (str_contains($body, "'$name'")) {
                    $proofs[] = $test;
                    break;
                }
            }
        }

        $cells = [
            self::titleOf($page),
            '`' . str_replace(['resources/views/', 'resources/themes/default/', '.blade.php'], '', $page) . '`',
            self::list($address, 2) ?: 'part of another page',
            self::list(array_keys($guards), 3) ?: '-',
            implode('; ', $can) ?: 'shows only',
            self::PLACES[$page] ?? 'same address, same page',
            'the guard' . ($proofs === [] ? '' : ', ' . self::list($proofs, 2)),
        ];

        return '| ' . implode(' | ', array_map(static fn (string $cell): string => str_replace(['|', "\n"], ['\|', ' '], $cell), $cells)) . " |\n";
    }

    /** @param list<string> $names */
    private static function few(string $what, array $names): string
    {
        $names = array_map(static fn (string $name): string => '`' . (preg_match('/route\(\s*[\'"]([^\'"]+)/', $name, $route) ? $route[1] : trim(str_replace('`', '', $name))) . '`', $names);

        return $names === [] ? '' : $what . ' ' . self::list(array_values(array_unique($names)), 3);
    }

    /** @param list<string> $names */
    private static function list(array $names, int $most): string
    {
        return implode(', ', array_slice($names, 0, $most)) . (count($names) > $most ? ' and ' . (count($names) - $most) . ' more' : '');
    }

    private static function areaOf(string $page): string
    {
        foreach (PageInventory::AREAS as $folder => $area) {
            if (str_starts_with($page, $folder . '/')) {
                return $area;
            }
        }

        return 'partial';
    }

    private static function titleOf(string $page): string
    {
        $text = is_file(base_path($page)) ? (string) file_get_contents(base_path($page)) : '';
        if (preg_match('/@section\(\s*[\'"]title[\'"]\s*,\s*translate\(\s*[\'"]([^\'"]+)/', $text, $title)) {
            return Str::ucfirst(trim(str_replace('_', ' ', $title[1])));
        }
        $parts = explode('/', substr($page, 0, -strlen('.blade.php')));
        $name = array_pop($parts);

        return Str::ucfirst(trim(str_replace(['-', '_'], ' ', end($parts) . ': ' . ltrim($name, '_'))));
    }

    /** @return array<string, list<RegisteredRoute>> the routes whose controller names each template */
    private static function routesOfTheTemplates(): array
    {
        $drawnBy = [];
        foreach (Route::getRoutes() as $route) {
            [$class, $method] = array_pad(explode('@', $route->getActionName()), 2, '__invoke');
            if ($class === 'Closure' || !method_exists($class, $method)) {
                continue;
            }
            foreach (self::templatesNamedBy($class, $method) as $template) {
                $drawnBy[$template][$route->getName() ?: $route->uri()] = $route;
            }
        }

        return array_map('array_values', $drawnBy);
    }

    /** @return list<string> */
    private static function templatesNamedBy(string $class, string $method): array
    {
        static $known = [];
        if (isset($known["$class@$method"])) {
            return $known["$class@$method"];
        }

        $body = self::bodyOf($class, $method);
        preg_match_all('/\$this->(\w+)\(/', $body, $own);
        foreach (array_unique($own[1]) as $helper) {
            if (method_exists($class, $helper) && $helper !== $method) {
                $body .= self::bodyOf($class, $helper);
            }
        }
        preg_match_all('/[\'"]((?:[\w-]+::)?[\w-]+(?:\.[\w-]+)+)[\'"]/', $body, $names);
        preg_match_all('/\b(\w+)::(\w+)\[VIEW\]/', $body, $constants, PREG_SET_ORDER);
        foreach ($constants as [, $enum, $constant]) {
            foreach (['Admin', 'Vendor', 'Web'] as $side) {
                $listed = "App\\Enums\\ViewPaths\\$side\\$enum::$constant";
                if (defined($listed)) {
                    $names[1][] = constant($listed)[VIEW] ?? '';
                }
            }
        }

        $templates = [];
        foreach ($names[1] as $name) {
            $name = str_replace('theme.', '', $name);
            $path = str_replace('.', '/', Str::after($name, '::')) . '.blade.php';
            $folders = str_contains($name, '::') ? ['Modules/AI/resources/views/', 'Modules/Blog/resources/views/', 'Modules/TaxModule/resources/views/'] : ['resources/views/', 'resources/themes/default/'];
            foreach ($folders as $folder) {
                if (is_file(base_path($folder . $path))) {
                    $templates[] = $folder . $path;
                }
            }
        }

        return $known["$class@$method"] = array_values(array_unique($templates));
    }

    private static function bodyOf(string $class, string $method): string
    {
        $code = new ReflectionMethod($class, $method);
        if ($code->getFileName() === false || str_contains($code->getFileName(), '/vendor/')) {
            return '';
        }

        return implode('', array_slice(file($code->getFileName()), $code->getStartLine() - 1, $code->getEndLine() - $code->getStartLine() + 1));
    }

    /** @return array<string, string> */
    private static function textOfTheTests(): array
    {
        $texts = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('tests'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getFilename(), 'Test.php') && !str_starts_with($file->getFilename(), 'SaudiRouteSurface')) {
                $texts[$file->getBasename('.php')] = str_replace('"', "'", (string) file_get_contents($file->getPathname()));
            }
        }
        ksort($texts);

        return $texts;
    }
}
