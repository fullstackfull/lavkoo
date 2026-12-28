<?php

namespace Tests\Feature\Storefront;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * A page that says something went wrong may be asked for because the database went away. So every one of them is drawn here with a
 * connection that leads nowhere, in the reader's own language, with its own picture and a way on.
 */
final class ARefusalNeedsNothingOfTheShopTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.nowhere' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'none', 'username' => 'none', 'password' => ''],
            'database.default' => 'nowhere',
            'cache.default' => 'array',
        ]);
        cache()->flush();
    }

    /** @return array<string, array{string}> */
    public static function refusals(): array
    {
        $names = array_map(static fn (string $file): string => basename($file, '.blade.php'), glob(dirname(__DIR__, 3) . '/resources/views/errors/*.blade.php') ?: []);

        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    #[DataProvider('refusals')]
    public function test_it_is_drawn_while_no_database_answers(string $name): void
    {
        foreach (['ar' => 'rtl', 'en' => 'ltr'] as $language => $direction) {
            session()->flush();
            $request = Request::create(uri: '/a-page', server: ['HTTP_ACCEPT_LANGUAGE' => $language]);
            $request->setLaravelSession($this->app['session.store']);
            $this->app->instance('request', $request);

            $page = view("errors.{$name}", ['exception' => new HttpException((int) $name)])->render();

            $this->assertStringContainsString("dir=\"{$direction}\"", $page);
            $this->assertMatchesRegularExpression($language === 'ar' ? '/<h1>[^<]*\p{Arabic}/u' : '/<h1>[A-Z]/', $page);
            $this->assertStringContainsString('assets/lavkoo/scenes/', $page);
            $this->assertStringContainsString('lk-lone__do', $page);
        }
    }
}
