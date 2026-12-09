<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The application's event wiring is real: every observer is registered, every listener is reachable, and no file claims a wiring
 * it does not have.
 *
 * Both halves of this are the same hazard. An observer and a listener are the two kinds of class in a Laravel application that do
 * nothing until something elsewhere connects them, and whose being connected cannot be read off the file. Round 19 found six such
 * files, dead since before this programme began, and one line that would have been worse than any of them.
 *
 * An observer is a file that does nothing until somebody writes `Model::observe(...)` somewhere else. That makes it the one kind of
 * class whose being dead looks exactly like its being alive: the file is there, it is named for the model it belongs to, its methods
 * are named for the events, and a reader has no way to tell from it whether a single line of it has ever run.
 *
 * **The five observers.** `OrderObserver`, `ProductObserver`, `BusinessSettingsObserver`, `CurrencyObserver`, `TranslationObserver`:
 *
 * None of the five was named by `ObserverServiceProvider`. All five called `$model->flushCache()`, which is defined on no model, no
 * trait and no class the framework puts behind one -- so registering any of them, which is what a reader who noticed the gap would
 * have done, would have thrown `BadMethodCallException` on the first save of a settings row, a currency or a translation. Two of them,
 * `OrderObserver` and `ProductObserver`, had their bodies commented out already, by somebody who met that wall and stopped there.
 *
 * Nothing was lost by deleting them, and this is why -- measured, not assumed: the invalidation the three live-bodied ones looked like
 * they provided is done by the models themselves. `BusinessSetting::boot()` and `Currency::boot()` each register `saved` and `deleted`
 * hooks that call `cacheRemoveByType()`, and translations are not cached under any key at all.
 *
 * **The event map that was a loaded gun.** `app/Providers/EventServiceProvider.php` declared 23 event-to-listener mappings and was
 * commented out of `bootstrap/providers.php`. Nothing was missing: the application relies on Laravel's listener auto-discovery, which
 * registers 24 events from `app/Listeners` -- all 23 the file declared, plus `OrderReceivedNotifySellerEvent`, which somebody added
 * later and never put in the map. So the file was redundant AND a step behind. The harm was in the commented line above it: a reader who
 * noticed a provider missing from the list and uncommented it would have registered all 23 a second time, and every order e-mail, every
 * refund notice and every push would have gone out twice. Both are deleted.
 *
 * Four rules:
 *
 *   1. **Every observer file is named by `ObserverServiceProvider`.** This is the rule the five broke. It is also the rule that keeps
 *      the `flushCache()` half true without being checked for separately: an observer the provider names runs in this suite, so a call
 *      to a method that exists nowhere is an error in some other test rather than a silent nothing.
 *   2. **Every public method of an observer is named for an Eloquent model event.** A method named `updatd` is registered by Laravel
 *      and then never called, which is the same silence by a different route and would be caught by nothing else here.
 *   3. **Every listener in `app/Listeners/` can be discovered**, which means a `handle` or `__invoke` whose first parameter is typed
 *      as a class. Discovery is the application's only listener wiring, and it finds nothing else: a listener whose parameter somebody
 *      makes untyped, or renames the method of, stops being called and says nothing about it.
 *   4. **No provider carries a listener map.** `$listen` and `withEvents()` are how the deleted file came to exist, and a second copy
 *      of the wiring is a copy that goes out of date and doubles what it does register. Discovery is the one wiring. A class whose
 *      methods a subscriber names is registered with `Event::subscribe`, as `AppServiceProvider` does for the authentication events,
 *      because discovery cannot see those names.
 *
 * Teeth, each confirmed red before this was committed: a new file in `app/Observers/` that the provider does not name; a method renamed
 * from `updated` to `updatedd` in a registered observer; the type removed from a listener's `handle` parameter; a `protected $listen`
 * put back in a provider.
 */
class EveryObserverAndListenerIsReallyWiredTest extends TestCase
{
    /**
     * The Eloquent model events an observer method may be named for, as `Illuminate\Database\Eloquent\Concerns\HasEvents::$observables`
     * and `registerObserver()` read them, plus the two `SoftDeletes` adds.
     */
    private const MODEL_EVENTS = [
        'retrieved',
        'creating', 'created',
        'updating', 'updated',
        'saving', 'saved',
        'deleting', 'deleted',
        'trashed',
        'forceDeleting', 'forceDeleted',
        'restoring', 'restored',
        'replicating',
    ];

    /**
     * An observer file the provider deliberately does not name, and the reason. Empty, and that is the state to keep: a file here is
     * a class whose being dead is somebody's decision rather than an accident, and there is no such decision to record.
     *
     * @var array<string, string>
     */
    private const NOT_REGISTERED_ON_PURPOSE = [];

    public function test_every_observer_file_is_registered_by_the_provider(): void
    {
        $provider = file_get_contents($this->repositoryPath('app/Providers/ObserverServiceProvider.php'));

        $unregistered = [];
        foreach ($this->observerFiles() as $class) {
            if (array_key_exists($class, self::NOT_REGISTERED_ON_PURPOSE)) {
                continue;
            }
            if (!str_contains($provider, $class . '::class')) {
                $unregistered[] = $class;
            }
        }

        $this->assertSame(
            [],
            $unregistered,
            "app/Observers holds a class ObserverServiceProvider never registers, so none of it runs: " . implode(', ', $unregistered)
                . ". Register it, delete it, or declare it in NOT_REGISTERED_ON_PURPOSE with the reason it stays dead.",
        );
    }

    public function test_every_observer_the_provider_registers_is_in_the_tree(): void
    {
        $provider = file_get_contents($this->repositoryPath('app/Providers/ObserverServiceProvider.php'));
        preg_match_all('/App\\\\Observers\\\\([A-Za-z]+)/', $provider, $named);

        $files = $this->observerFiles();
        $missing = array_values(array_diff(array_unique($named[1]), $files));

        $this->assertSame([], $missing, 'the provider names an observer class that is not in app/Observers: ' . implode(', ', $missing));
    }

    public function test_every_method_of_every_observer_is_named_for_a_model_event(): void
    {
        $notAnEvent = [];
        foreach ($this->observerFiles() as $class) {
            $fullyQualified = 'App\\Observers\\' . $class;
            $this->assertTrue(class_exists($fullyQualified), $fullyQualified . ' does not load');

            foreach ((new \ReflectionClass($fullyQualified))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isConstructor() || $method->isStatic() || $method->class !== $fullyQualified) {
                    continue;
                }
                if (!in_array($method->getName(), self::MODEL_EVENTS, true)) {
                    $notAnEvent[] = $class . '::' . $method->getName() . '()';
                }
            }
        }

        $this->assertSame(
            [],
            $notAnEvent,
            'a public method of an observer is named for no Eloquent event, so Laravel registers nothing for it and it never runs: '
                . implode(', ', $notAnEvent),
        );
    }

    public function test_every_listener_in_the_tree_can_be_discovered(): void
    {
        $unreachable = [];
        foreach (glob($this->repositoryPath('app/Listeners/*.php')) ?: [] as $file) {
            $class = 'App\\Listeners\\' . basename($file, '.php');
            $this->assertTrue(class_exists($class), $class . ' does not load');

            $listener = new \ReflectionClass($class);
            if ($listener->isAbstract()) {
                continue;
            }

            $discoverable = false;
            foreach (['handle', '__invoke'] as $method) {
                if (!$listener->hasMethod($method)) {
                    continue;
                }
                $parameters = $listener->getMethod($method)->getParameters();
                $first = $parameters === [] ? null : $parameters[0]->getType();
                if ($first instanceof \ReflectionNamedType && !$first->isBuiltin()) {
                    $discoverable = true;
                }
            }

            if (!$discoverable) {
                $unreachable[] = $class;
            }
        }

        $this->assertSame(
            [],
            $unreachable,
            'a listener carries no handle() or __invoke() with a typed event parameter, so discovery -- the only listener wiring this '
                . 'application has -- cannot find it and the notifications it sends are never sent: ' . implode(', ', $unreachable),
        );
    }

    public function test_no_provider_declares_a_listener_map_of_its_own(): void
    {
        $withAMap = [];
        foreach (glob($this->repositoryPath('app/Providers/*.php')) ?: [] as $file) {
            $source = file_get_contents($file);
            if (preg_match('/\$listen\s*=\s*\[/', $source) === 1 || str_contains($source, 'withEvents(')) {
                $withAMap[] = basename($file);
            }
        }

        $this->assertSame(
            [],
            $withAMap,
            'a provider carries a second copy of the listener wiring, which is how the deleted EventServiceProvider came to declare '
                . '23 mappings that discovery already had and one it did not: ' . implode(', ', $withAMap),
        );
    }

    /** @return list<string> */
    private function observerFiles(): array
    {
        $classes = [];
        foreach (glob($this->repositoryPath('app/Observers/*.php')) ?: [] as $file) {
            $classes[] = basename($file, '.php');
        }
        sort($classes);

        $this->assertNotEmpty($classes, 'app/Observers is empty, which would make every assertion here pass for the wrong reason');

        return $classes;
    }

    private function repositoryPath(string $relative): string
    {
        return dirname(__DIR__, 3) . '/' . $relative;
    }
}
