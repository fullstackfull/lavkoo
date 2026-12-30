<?php

namespace Tests\Support;

use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\Blade;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds every place the application reads the key of a storefront, and says whether it asked for the SHOP or for the COUNTRY the shop stands in.
 *
 * They are one code for every storefront the platform ships with, so a reader that takes one for the other is right today and wrong on the day a second
 * shop opens in a country, with nothing to see in between. What tells them apart is the NAME of what is read, and this reads the names:
 *
 *  - {@see STOREFRONT}: `->storefront` of the context, `StorefrontCatalog::storefront()`, the shop of a cart or a recorded row, and the resolver's lists
 *    of shops and what their entries say;
 *  - {@see COUNTRY}: `->country` of the context, `StorefrontCatalog::country()`, `StorefrontCatalog::countryOfTheVisitor()`, `StorefrontCurrency::countryInForce()`, every question put to
 *    {@see StorefrontCountry}, and the resolver's `countryOf()`, `countriesServed()` and `countriesOffered()`;
 *  - {@see STORED}: the key as it is stored -- the `storefront_country` column of a row, however it is spelled, and the entries of
 *    `gcc.storefronts.countries` themselves. The name says nothing there: an order's names the shop it was sold in, a gateway account's the country it is
 *    kept for. Only the reader knows, so the census asks each of them, method by method.
 *
 * The code is read as a syntax tree, so a context is recognised however it is reached -- a parameter, a property, a variable it was assigned to, or the
 * end of a chain -- and an address's or a customer's `->country` is not taken for one. `StorefrontResolver::defaultCountry()` is neither: the default
 * storefront is always its country's own shop, so its key is its country, and the resolver refuses to be built where it would not be.
 *
 * What it does not follow is a value handed on: a method given `string $country` is not read again inside. It is the caller that chose which of the two to
 * hand over, and the caller is here.
 */
final class StorefrontKeyReaderScanner
{
    public const COUNTRY = 'COUNTRY';

    public const STOREFRONT = 'STOREFRONT';

    public const STORED = 'STORED';

    private const ROOTS = ['app', 'Modules', 'routes', 'bootstrap', 'database/seeders', 'resources/views', 'resources/themes'];

    /** The classes whose instances are followed from where they are made to where they are asked. */
    private const FOLLOWED = [StorefrontContext::class, StorefrontResolver::class, StorefrontCurrency::class];

    /** What a followed class is made by, beside its constructor and the container. */
    private const MAKERS = [
        StorefrontContext::class . '::current' => StorefrontContext::class,
        StorefrontResolver::class . '::fromconfig' => StorefrontResolver::class,
        StorefrontResolver::class . '->context' => StorefrontContext::class,
        StorefrontResolver::class . '->contextforrequest' => StorefrontContext::class,
        StorefrontResolver::class . '->contextofrecordedcountry' => StorefrontContext::class,
    ];

    /** Every question whose answer is one of the two. */
    private const QUESTIONS = [
        StorefrontContext::class . '->storefront' => self::STOREFRONT,
        StorefrontContext::class . '->country' => self::COUNTRY,
        StorefrontCatalog::class . '::storefront' => self::STOREFRONT,
        StorefrontCatalog::class . '::country' => self::COUNTRY,
        StorefrontCatalog::class . '::countryofthevisitor' => self::COUNTRY,
        StorefrontCatalog::class . '::countryofcartgroup' => self::STOREFRONT,
        StorefrontCatalog::class . '::countriesofcartgroups' => self::STOREFRONT,
        StorefrontCatalog::class . '::solemarketof' => self::STOREFRONT,
        StorefrontCurrency::class . '->storefrontinforce' => self::STOREFRONT,
        StorefrontCurrency::class . '->countryinforce' => self::COUNTRY,
        StorefrontResolver::class . '->resolve' => self::STOREFRONT,
        StorefrontResolver::class . '->contextofrecordedcountry' => self::STOREFRONT,
        StorefrontResolver::class . '::recordedstorefront' => self::STOREFRONT,
        StorefrontResolver::class . '->currencyof' => self::STOREFRONT,
        StorefrontResolver::class . '->countryofpathprefix' => self::STOREFRONT,
        StorefrontResolver::class . '->servesstorefront' => self::STOREFRONT,
        StorefrontResolver::class . '->configuredcountries' => self::STOREFRONT,
        StorefrontResolver::class . '->storefrontsoffered' => self::STOREFRONT,
        StorefrontResolver::class . '->reachablecountries' => self::STOREFRONT,
        StorefrontResolver::class . '->activestorefronts' => self::STOREFRONT,
        StorefrontResolver::class . '->countryof' => self::COUNTRY,
        StorefrontResolver::class . '->countriesserved' => self::COUNTRY,
        StorefrontResolver::class . '->countriesoffered' => self::COUNTRY,
    ];

    /** Where a reading stands that is in no method: a constant or a property of the class, or the body of a file that has none. */
    public const OUTSIDE = '-';

    private const COLUMN = 'storefront_country';

    private const CONFIGURED = 'gcc.storefronts.countries';

    /** @return array<string, array<string, list<array{line: int, method: string, what: string}>>> file, relative to the application => what it asks, by its meaning */
    public static function readings(): array
    {
        $found = [];

        foreach (self::files() as $path => $code) {
            $found[$path] = self::readingsIn(code: $code, isAView: str_ends_with($path, '.blade.php'));
        }
        ksort($found);

        return array_filter($found);
    }

    /** @return array<string, list<array{line: int, method: string, what: string}>> what is asked in this code, by its meaning; a meaning nothing asks for is left out */
    public static function readingsIn(string $code, bool $isAView = false): array
    {
        return self::askedIn($isAView ? Blade::compileString($code) : $code);
    }

    /** @return iterable<string, string> relative path => code, of every file that could hold a reading */
    private static function files(): iterable
    {
        foreach (self::ROOTS as $root) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root), RecursiveDirectoryIterator::SKIP_DOTS));

            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                $path = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');

                if ($file->getExtension() !== 'php' || str_contains($path, '/tests/') || str_contains($path, '/database/migrations/')) {
                    continue;
                }

                $code = (string) file_get_contents($file->getPathname());

                if (stripos($code, 'storefront') !== false) {
                    yield $path => $code;
                }
            }
        }
    }

    /** @return array<string, list<array{line: int, method: string, what: string}>> */
    private static function askedIn(string $code): array
    {
        $tree = (new ParserFactory())->createForHostVersion()->parse($code) ?? [];
        $tree = (new NodeTraverser(new NameResolver()))->traverse($tree);
        $held = self::whatHoldsAFollowedClass($tree);
        $methods = (new NodeFinder())->findInstanceOf($tree, ClassMethod::class);
        $class = (new NodeFinder())->findFirstInstanceOf($tree, ClassLike::class)?->namespacedName?->toString();
        $asked = [];

        foreach ((new NodeFinder())->find($tree, static fn (Node $node): bool => true) as $node) {
            [$meaning, $what] = self::askedBy(node: $node, held: $held, itself: $class);

            if ($meaning !== null) {
                $asked[$meaning][] = ['line' => $node->getStartLine(), 'method' => self::methodAround(node: $node, methods: $methods), 'what' => $what];
            }
        }

        return $asked;
    }

    /** @param list<ClassMethod> $methods */
    private static function methodAround(Node $node, array $methods): string
    {
        foreach ($methods as $method) {
            if ($method->getStartFilePos() <= $node->getStartFilePos() && $node->getEndFilePos() <= $method->getEndFilePos()) {
                return $method->name->toString();
            }
        }

        return self::OUTSIDE;
    }

    /**
     * @param array<string, string> $held
     * @param string|null $itself the class of the file, which its own `self::` names
     * @return array{0: ?string, 1: string}
     */
    private static function askedBy(Node $node, array $held, ?string $itself): array
    {
        if ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier) {
            $class = $node->class->toString();

            if ($class === StorefrontCountry::class) {
                return [self::COUNTRY, 'StorefrontCountry::' . $node->name . '()'];
            }
            $question = $class . '::' . strtolower($node->name->toString());

            return [self::QUESTIONS[$question] ?? null, class_basename($class) . '::' . $node->name . '()'];
        }

        if (($node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch || $node instanceof MethodCall || $node instanceof NullsafeMethodCall) && $node->name instanceof Identifier) {
            $class = self::classOf(expression: $node->var, held: $held);

            if ($class !== null) {
                return [self::QUESTIONS[$class . '->' . strtolower($node->name->toString())] ?? null, class_basename($class) . '->' . $node->name];
            }

            return $node->name->toString() === self::COLUMN ? [self::STORED, 'the column of a row'] : [null, ''];
        }

        if ($node instanceof String_ || $node instanceof InterpolatedStringPart) {
            return match (true) {
                str_contains($node->value, self::COLUMN) => [self::STORED, 'the column of a row'],
                str_contains($node->value, self::CONFIGURED) => [self::STORED, 'the configured entries'],
                default => [null, ''],
            };
        }

        if ($node instanceof ClassConstFetch && $node->class instanceof Name && $node->name instanceof Identifier) {
            $named = $node->class->toString();

            return self::constantAskedFor(class: in_array($named, ['self', 'static'], true) ? (string) $itself : $named, constant: $node->name->toString());
        }

        return [null, ''];
    }

    /**
     * A constant that is the name of the column, whatever its class calls it and whichever class it is of, or the attribute that says which market's path a
     * request came in under.
     *
     * @return array{0: ?string, 1: string}
     */
    private static function constantAskedFor(string $class, string $constant): array
    {
        if ($class === StorefrontPathPrefix::class && $constant === 'SERVED_COUNTRY') {
            return [self::STOREFRONT, 'the market of the path'];
        }
        $isTheColumn = str_starts_with($class, 'App\\') && class_exists($class) && $constant !== 'class'
            && defined($class . '::' . $constant) && constant($class . '::' . $constant) === self::COLUMN;

        return $isTheColumn ? [self::STORED, 'the column of a row'] : [null, ''];
    }

    /**
     * The variables, properties and methods of one file that hold a followed class, each with the class. A name is one thing in a file here, which a file
     * that called two unrelated things `$context` would break; no file does, and the names are asked again until none is added, so an assignment from an
     * assignment is followed.
     *
     * @param list<Node> $tree
     * @return array<string, string>
     */
    private static function whatHoldsAFollowedClass(array $tree): array
    {
        $finder = new NodeFinder();
        $held = [];

        foreach ($finder->findInstanceOf($tree, Param::class) as $parameter) {
            $class = self::followedIn($parameter->type);
            if ($class !== null && $parameter->var instanceof Variable && is_string($parameter->var->name)) {
                $held['$' . $parameter->var->name] = $class;
                $held['->' . $parameter->var->name] = $class;
            }
        }
        foreach ($finder->findInstanceOf($tree, Property::class) as $property) {
            $class = self::followedIn($property->type);
            foreach ($class === null ? [] : $property->props as $declared) {
                $held['->' . $declared->name] = $class;
            }
        }
        foreach ($finder->findInstanceOf($tree, ClassMethod::class) as $method) {
            $class = self::followedIn($method->returnType);
            if ($class !== null) {
                $held['()' . strtolower($method->name->toString())] = $class;
            }
        }
        foreach ($finder->findInstanceOf($tree, Class_::class) as $class) {
            if ($class->namespacedName !== null && in_array($class->namespacedName->toString(), self::FOLLOWED, true)) {
                $held['$this'] = $class->namespacedName->toString();
            }
        }

        do {
            $known = count($held);
            foreach ($finder->findInstanceOf($tree, Assign::class) as $assignment) {
                $class = self::classOf(expression: $assignment->expr, held: $held);
                $name = self::nameOf($assignment->var);
                if ($class !== null && $name !== null) {
                    $held[$name] ??= $class;
                }
            }
        } while (count($held) > $known);

        return $held;
    }

    private static function followedIn(?Node $type): ?string
    {
        $name = $type instanceof NullableType ? $type->type : $type;

        return $name instanceof Name && in_array($name->toString(), self::FOLLOWED, true) ? $name->toString() : null;
    }

    private static function nameOf(Node $expression): ?string
    {
        return match (true) {
            $expression instanceof Variable && is_string($expression->name) => '$' . $expression->name,
            ($expression instanceof PropertyFetch || $expression instanceof NullsafePropertyFetch) && $expression->name instanceof Identifier
                && $expression->var instanceof Variable && $expression->var->name === 'this' => '->' . $expression->name,
            default => null,
        };
    }

    /** @param array<string, string> $held */
    private static function classOf(Node $expression, array $held): ?string
    {
        $name = self::nameOf($expression);

        if ($name !== null) {
            return $held[$name] ?? null;
        }

        return match (true) {
            $expression instanceof Assign => self::classOf($expression->expr, $held),
            $expression instanceof Ternary => ($expression->if !== null ? self::classOf($expression->if, $held) : self::classOf($expression->cond, $held)) ?? self::classOf($expression->else, $held),
            $expression instanceof Coalesce => self::classOf($expression->left, $held) ?? self::classOf($expression->right, $held),
            $expression instanceof Match_ => array_reduce($expression->arms, static fn (?string $class, $arm): ?string => $class ?? self::classOf($arm->body, $held)),
            $expression instanceof New_ && $expression->class instanceof Name => self::followedIn($expression->class),
            $expression instanceof FuncCall => in_array($expression->name instanceof Name ? $expression->name->getLast() : null, ['app', 'resolve'], true) ? self::askedOfTheContainer($expression) : null,
            $expression instanceof StaticCall && $expression->class instanceof Name && $expression->name instanceof Identifier => in_array(strtolower($expression->class->toString()), ['self', 'static'], true)
                ? ($held['()' . strtolower($expression->name->toString())] ?? null)
                : (self::MAKERS[$expression->class->toString() . '::' . strtolower($expression->name->toString())] ?? null),
            ($expression instanceof MethodCall || $expression instanceof NullsafeMethodCall) && $expression->name instanceof Identifier => self::answeredBy($expression, $held),
            default => null,
        };
    }

    /** @param array<string, string> $held */
    private static function answeredBy(MethodCall|NullsafeMethodCall $call, array $held): ?string
    {
        $method = strtolower($call->name->toString());

        if ($call->var instanceof Variable && $call->var->name === 'this' && isset($held['()' . $method])) {
            return $held['()' . $method];
        }
        if (in_array($method, ['make', 'makewith', 'get'], true)) {
            return self::askedOfTheContainer($call);
        }
        $on = self::classOf($call->var, $held);

        return $on === null ? null : (self::MAKERS[$on . '->' . $method] ?? null);
    }

    private static function askedOfTheContainer(FuncCall|MethodCall|NullsafeMethodCall $call): ?string
    {
        $asked = $call->args[0]->value ?? null;

        return $asked instanceof ClassConstFetch && $asked->class instanceof Name ? self::followedIn($asked->class) : null;
    }
}
