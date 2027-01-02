<?php

namespace Tests\Feature\Security;

use FilesystemIterator;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ReadsRouteMiddleware;
use Tests\TestCase;

/**
 * A guard on an address and nothing in the form that posts to it is an action nobody can carry out (g:297, G-14).
 *
 * Two middleware of the panel read what a person types about the action itself: the one that asks for the password again, and the one that asks a
 * second person and wants to know why. Each reads it out of the request the action carries, so each form that posts to a guarded address carries
 * the field, and says for which kind of change it asks. This reads every form of the panel out of its view and every guarded address out of the
 * route table, and holds the two against each other: a guarded address that gains a form, or a form that loses its field, is red here.
 */
class EveryFormOfAGuardedAddressCarriesItsFieldsTest extends TestCase
{
    use ReadsRouteMiddleware;

    private const ASKS_AGAIN = 'admin_step_up';

    private const ASKS_A_SECOND_PERSON = 'second_approver:';

    /** The addresses no form of a view posts to, and where the test of what they are sent is instead. */
    private const SENT_WITHOUT_A_FORM = [
        'admin/custom-role/delete' => 'a button in the list of roles; its dialog draws the fields (AdminStepUpTest)',
    ];

    /**
     * The six forms on the card of a storefront have always had a typed reason of their own, and one sentence on the card speaks for all of them. The switch
     * between one country and several asks for its reason the same way.
     */
    private const ASK_FOR_THEIR_OWN_REASON = [
        'admin/storefronts/{country}/ready', 'admin/storefronts/{country}/activate', 'admin/storefronts/{country}/pause',
        'admin/storefronts/{country}/resume', 'admin/storefronts/{country}/default', 'admin/storefronts/default/withdraw',
        'admin/storefronts/several-countries/on', 'admin/storefronts/several-countries/off',
    ];

    public function test_every_guarded_address_has_a_form_and_the_form_carries_the_password(): void
    {
        $forms = $this->formsByAddress();
        $without = [];
        $checked = 0;

        foreach ($this->addressesThat(ask: self::ASKS_AGAIN) as $address => $route) {
            if (isset(self::SENT_WITHOUT_A_FORM[$address])) {
                $this->assertArrayNotHasKey($address, $forms, "{$address} has a form now, so it is checked like the others");

                continue;
            }

            $this->assertArrayHasKey($address, $forms, "{$address} asks for the password again and no form of the panel posts to it");
            foreach ($this->guardedAmong(forms: $forms[$address], route: $route, ask: self::ASKS_AGAIN) as $form) {
                $checked++;
                if (!$this->carries(form: $form, component: 'x-k.step-up')) {
                    $without[] = "{$form['view']} -> {$address}";
                }
            }
        }

        $this->assertSame([], $without, 'these forms post to an address that asks for the password and have no field for it');
        $this->assertGreaterThanOrEqual(50, $checked, 'the walk found almost no form, so it is reading the wrong views and proves nothing');
    }

    /** The word the form gives its component is the word its route gives the middleware, or the form asks for a reason while another policy is on. */
    public function test_every_form_that_may_wait_for_a_second_person_says_so_for_the_same_kind_of_change(): void
    {
        $forms = $this->formsByAddress();
        $wrong = [];
        $checked = 0;

        foreach ($this->addressesThat(ask: self::ASKS_A_SECOND_PERSON) as $address => $route) {
            $action = $this->kindOfChange(route: $route);

            foreach ($this->guardedAmong(forms: $forms[$address] ?? [], route: $route, ask: self::ASKS_A_SECOND_PERSON) as $form) {
                $checked++;
                $this->assertSame(
                    $this->stepsGuarded(route: $route, ask: self::ASKS_AGAIN),
                    array_slice($this->stepsGuarded(route: $route, ask: self::ASKS_A_SECOND_PERSON), 1),
                    "{$address}: the two guards of one address name the same steps",
                );
                $saysSo = in_array($address, self::ASK_FOR_THEIR_OWN_REASON, true)
                    ? str_contains($form['page'], "<x-k.second-approver action=\"{$action}\" :words=\"false\" />") && str_contains($form['source'], 'name="reason"')
                    : $this->carries(form: $form, component: 'x-k.step-up', attribute: "action=\"{$action}\"");

                if (!$saysSo) {
                    $wrong[] = "{$form['view']} -> {$address} ({$action})";
                }
            }
        }

        $this->assertSame([], $wrong, 'these forms may wait for a second person and do not say so, or say it for another kind of change');
        $this->assertGreaterThanOrEqual(40, $checked, 'the walk found almost no form, so it is reading the wrong views and proves nothing');
    }

    /**
     * A button that deletes a row sends a form that has no button of its own: the script asks first, in a dialog that draws the fields of that form
     * and puts them in it before it is sent.
     */
    public function test_the_script_that_asks_before_a_form_deletes_draws_the_fields_of_the_form_and_sends_them_with_it(): void
    {
        $script = (string) file_get_contents(base_path('public/assets/backend/admin/js/custom.js'));

        $this->assertSame(1, preg_match('/\$\("\.delete-data"\)\.on\(.*?\n\}\);\n/s', $script, $listener));
        $this->assertStringContainsString('= PanelConfirmation.fieldsOf(form);', $listener[0], 'the dialog opens without the fields');
        $this->assertStringContainsString('PanelConfirmation.under(', $listener[0], 'the dialog does not draw them');
        $this->assertStringContainsString('form.append(asked);', $listener[0], 'the form is sent without what was typed in them');
    }

    /**
     * The button that deletes a role has no form: a script of the layout listens to it, asks in a dialog and sends the answer itself. More than one
     * script of the layout listens, and the dialog a person sees is the one that was opened last, so each of them draws the fields and sends them.
     */
    public function test_every_script_that_listens_to_a_button_without_a_form_draws_its_fields_and_sends_what_was_typed(): void
    {
        $layout = (string) file_get_contents(resource_path('views/layouts/admin/partials/_script-partials.blade.php'));
        preg_match_all("/dynamicAsset\\(path: ?'([^']+\.js)'\\)/", $layout, $loaded);
        $listeners = 0;

        foreach ($loaded[1] as $path) {
            if (preg_match('/\$\("\.delete-data-without-form"\)\.on\(.*?\n\}\n/s', (string) file_get_contents(base_path($path)), $listener) !== 1) {
                continue;
            }

            $listeners++;
            $this->assertStringContainsString('= PanelConfirmation.fieldsOf(this);', $listener[0], "{$path} opens a dialog without the fields");
            $this->assertStringContainsString('...PanelConfirmation.valuesOf(asked)', $listener[0], "{$path} does not send what was typed in them");
        }

        $this->assertContains('public/assets/backend/admin/js/common/panel-confirmation.js', $loaded[1]);
        $this->assertGreaterThanOrEqual(1, $listeners, 'no script of the layout listens to the button any more, so nothing sends it');
    }

    /** @return array<string, RoutingRoute> by address, the routes of the panel that hold a middleware that begins this way */
    private function addressesThat(string $ask): array
    {
        $found = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            foreach ($this->declaredMiddleware(route: $route) as $middleware) {
                if (str_starts_with($middleware, $ask)) {
                    $found[$route->uri()] = $route;
                }
            }
        }
        ksort($found);

        return $found;
    }

    /**
     * The forms that send a step the address guards. An address that ends in the step may guard only some of its steps, and the form that sends
     * another one says which it sends.
     *
     * @param list<array{method: string, view: string, source: string, page: string}> $forms
     * @return list<array{method: string, view: string, source: string, page: string}>
     */
    private function guardedAmong(array $forms, RoutingRoute $route, string $ask): array
    {
        // Two routes may share an address, one that changes and one that deletes, and only one of them waits for a second person.
        $forms = $ask === self::ASKS_A_SECOND_PERSON ? array_values(array_filter($forms, static fn (array $form): bool => $form['method'] === $route->methods()[0])) : $forms;
        $steps = $this->stepsGuarded(route: $route, ask: $ask);
        $steps = $ask === self::ASKS_A_SECOND_PERSON ? array_slice($steps, 1) : $steps;

        return $steps === [] ? $forms : array_values(array_filter(
            $forms,
            static fn (array $form): bool => preg_match('/\baction\s*=\s*"[^"]*\'action\'\s*=>\s*\'([^\']+)\'/', $form['source'], $sent) !== 1 || in_array($sent[1], $steps, true),
        ));
    }

    /** @return list<string> what the guard of a route is given: for a second person the kind of change first, and then for both the steps they guard */
    private function stepsGuarded(RoutingRoute $route, string $ask): array
    {
        $name = rtrim($ask, ':');
        $guard = array_filter($this->declaredMiddleware(route: $route), static fn (string $one): bool => $one === $name || str_starts_with($one, $name . ':'));

        return array_values(array_filter(explode(',', substr((string) reset($guard), strlen($name) + 1))));
    }

    private function kindOfChange(RoutingRoute $route): string
    {
        $asks = array_filter($this->declaredMiddleware(route: $route), static fn (string $middleware): bool => str_starts_with($middleware, self::ASKS_A_SECOND_PERSON));

        return explode(',', substr((string) reset($asks), strlen(self::ASKS_A_SECOND_PERSON)))[0];
    }

    /**
     * Whether the component stands in the form, or beside it and names it: a form of one button keeps its fields where the eye is. Fields that wait
     * for a dialog are no answer for a form with a button of its own, which is pressed without one.
     *
     * @param array{method: string, view: string, source: string, page: string} $form
     */
    private function carries(array $form, string $component, string $attribute = ''): bool
    {
        $tag = '/<' . preg_quote($component, '/') . '\b(?:[^>"]|"[^"]*")*>/';
        preg_match_all($tag, $form['source'], $within);
        preg_match_all($tag, $form['page'], $onThePage);
        $named = preg_match('/<form\b[^>]*\bid="([^"]+)"/', $form['source'], $id) === 1 ? "form=\"{$id[1]}\"" : null;
        $itsOwn = [...$within[0], ...array_filter($onThePage[0], static fn (string $one): bool => $named !== null && str_contains($one, " {$named}"))];
        $hasAButton = str_contains($form['source'], '<button');

        return array_filter(
            $itsOwn,
            static fn (string $one): bool => str_contains($one, $attribute) && !($hasAButton && str_contains($one, ' dialog ')),
        ) !== [];
    }

    /** @return array<string, list<array{method: string, view: string, source: string, page: string}>> every form of a view that changes something, by the address it posts to */
    private function formsByAddress(): array
    {
        $forms = [];
        foreach ($this->views() as $view => $written) {
            if (!str_contains($written, '<form')) {
                continue;
            }
            $page = $this->withItsParts(view: $written);
            preg_match_all('#<form\b.*?</form>#s', $written, $found);

            foreach ($found[0] as $source) {
                foreach ($this->routesOfThe(form: $source, shortNames: $this->shortNamesOf(view: $written)) as $route) {
                    $forms[$route->uri()][] = ['method' => $route->methods()[0], 'view' => $view, 'source' => $this->withItsParts(view: $source), 'page' => $page];
                }
            }
        }

        return $forms;
    }

    /** A view with the parts it draws written in their places: the fields of a form may stand in a part of their own. */
    private function withItsParts(string $view, int $deep = 0): string
    {
        return $deep > 3 ? $view : (string) preg_replace_callback(
            '/@include\(\s*\'([\w.-]+)\'/',
            function (array $drawn) use ($deep): string {
                $file = resource_path('views/' . str_replace('.', '/', $drawn[1]) . '.blade.php');

                return (is_file($file) ? $this->withItsParts(view: (string) file_get_contents($file), deep: $deep + 1) . "\n" : '') . $drawn[0];
            },
            $view,
        );
    }

    /**
     * The routes a form posts to, named by itself or by the page of a carrier's account: one, or both where the form chooses between two. Nothing
     * for a form that only reads: a search, or a filter of a list.
     *
     * @param array<string, string> $shortNames
     * @return list<RoutingRoute>
     */
    private function routesOfThe(string $form, array $shortNames = []): array
    {
        $withoutWhatBladePrints = (string) preg_replace('/\{\{.*?\}\}/s', '', $form);
        $postsSomething = preg_match('/<form\b[^>]*\bmethod\s*=\s*"post"/is', $withoutWhatBladePrints) === 1;
        if (!$postsSomething || preg_match('/\baction\s*=\s*"([^"]*)"/', $form, $action) !== 1) {
            return [];
        }
        preg_match_all('/(?:\broute|\$page->url)\(\s*(?:name:\s*)?\'([^\']+)\'/', $action[1], $names);

        // The page of a desk names its routes from the desk on.
        preg_match_all('/\$here->url\(\s*(?:route:\s*)?\'([^\']+)\'/', $action[1], $ofTheDesk);
        $named = [...$names[1], ...array_map(static fn (string $name): string => 'admin.fulfillment-providers.desk.' . $name, $ofTheDesk[1])];

        foreach ($shortNames as $short => $begins) {
            preg_match_all('/\$' . $short . '\(\s*\'([^\']+)\'/', $action[1], $ends);
            array_push($named, ...array_map(static fn (string $end): string => $begins . $end, $ends[1]));
        }

        return array_values(array_filter(array_map(static fn (string $name): ?RoutingRoute => Route::getRoutes()->getByName($name), $named)));
    }

    /** @return array<string, string> the closures of a view that name an address, each with what every name of it begins with */
    private function shortNamesOf(string $view): array
    {
        preg_match_all('/\$(\w+) = static fn \(string \$(\w+)[^)]*\): string => route\(\'([^\']+)\' \. \$\2,/', $view, $found);

        return array_combine($found[1], $found[3]);
    }

    /** @return iterable<string, string> */
    private function views(): iterable
    {
        foreach ([resource_path('views'), base_path('Modules')] as $root) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with($file->getPathname(), '.blade.php')) {
                    yield str_replace(base_path() . '/', '', $file->getPathname()) => (string) file_get_contents($file->getPathname());
                }
            }
        }
    }
}
