<?php

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The rules files of the web server, asked of a real Apache: every address the shop, its installer, the apps and the certificate authorities use
 * answers, whichever folder the domain points at, and what is not a page of the shop is refused.
 *
 * The Apache is a private one on a free port, over a folder that holds the two rules files and one small file per address. It runs no PHP, so an
 * address that reaches the application answers with the text of `index.php`. Where no Apache is installed the same addresses are read against the
 * patterns of the files, which is weaker and still catches a pattern that says too much or too little.
 */
class TheWebServerServesTheShopAndNothingElseTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const APPLICATION = 'the application answers';

    /** Behind every text, because the server sends a file of a few words as it is. */
    private const PADDING = 400;

    /** Files under the folder of the application that a visitor is given, by the path they have there. */
    private const SERVED = [
        'robots.txt', 'sitemap.xml', 'favicon.ico', 'firebase-messaging-sw.js', 'google1a2b3c4d5e6f7a8b.html', 'ads.txt', 'app-ads.txt', 'manifest.json',
        '.well-known/assetlinks.json', '.well-known/apple-app-site-association', '.well-known/acme-challenge/x_Yz-1', '.well-known/pki-validation/0A1B.txt',
        '.well-known/apple-developer-merchantid-domain-association', '.well-known/apple-developer-merchantid-domain-association.txt', '.well-known/security.txt', '.well-known/jwks.json',
        'storage/app/public/product/thumbnail/2026-01-01-a.webp', 'storage/app/public/chatting/list.zip', 'storage/app/public/seller/logo.png',
        'Modules/Gateways/public/assets/payment.css', 'Modules/TaxModule/module-assets/thumbnail.png',
        'public/assets/front-end/css/theme.css', 'public/assets/back-end/js/app.js', 'public/assets/lavkoo/fonts/a.woff2', 'public/assets/installation/logo.svg',
        'public/assets/back-end/img/placeholder/product.png', 'public/json/admin/lang/en.json', 'public/json/admin/admin_formatted_routes.json',
        'public/assets/product_bulk_format.xlsx', 'public/uploads/app-carousel/one.webp', 'public/Modules/TaxModule/module-assets/thumbnail.png',
        'public/.well-known/assetlinks.json', 'public/.well-known/apple-app-site-association', 'public/.well-known/apple-developer-merchantid-domain-association',
        'public/.well-known/acme-challenge/x_Yz-1', 'public/assets/front-end/js/pl.js', 'public/assets/front-end/img/keyboard.png', 'public/assets/front-end/js/environment.js', 'public/firebase-messaging-sw.js', 'public/favicon.ico',
        'public/robots.txt', 'public/sitemap.xml', 'public/storage/product/thumbnail/2026-01-01-a.webp', 'public/storage/chatting/list.zip',
        'public/packages/devrabiul/laravel-toaster-magic/js/laravel-toaster-magic.js',
    ];

    /** Files that are no page of the shop. */
    private const REFUSED = [
        '.env', '.env.bak', '.env.tmp', '.git/config', '.git/HEAD', '.gitignore', '.htaccess.bk', '.claude/notes/a.md', '.well-known/pki-validation/Models/index.php',
        'copy.sql', 'copy.sql.gz', 'copy.SQL', 'shop.sqlite', 'site.zip', 'site.tar.gz', 'site.rar', 'site.7z', 'error_log', 'debug.log', 'index.php.bak', 'index.php~',
        'test123.php', 'info.php', 'server.php', 'artisan', 'composer.json', 'composer.lock', 'composer.phar', 'package.json', 'package-lock.json', 'models.json',
        'routes.json', 'modules_statuses.json', 'backup.json', 'mySpecs.html', 'README.md', 'php.ini', 'phpunit.xml', 'webpack.mix.js', 'builder.sh', 'server.key', 'store.jks',
        'app/User.php', 'app/Traits/Payment.txt', 'backup/app/User.php', 'backup/assets/a.js', 'backups/a.txt', 'bootstrap/app.php', 'bootstrap/cache/config.php', 'config/app.php',
        'database/seeds/index.php', 'docs/gcc/README.txt', 'installation/activate_install_routes.txt', 'installation/backup/database.sql', 'resources/lang/en/messages.php',
        'resources/views/a.blade.php', 'routes/web/routes.php', 'scripts/deploy/backup.sh', 'tests/a.txt', 'vendor/autoload.php', 'vendor/a/readme.txt', 'node_modules/a/index.js',
        'storage/logs/laravel.log', 'storage/logs/laravel-2026-01-01.log', 'storage/app/private/a.pdf', 'storage/app/seller/paper.jpg', 'storage/oauth-private.key',
        'storage/framework/sessions/abc', 'storage/data/sidebar-search.json', 'storage/debugbar/a.json', 'storage/app/public/shell.php', 'storage/app/public/apple-login/2026-01-01-a.txt', 'storage/app/public/shell.phtml',
        'Modules/AI/config/config.php', 'Modules/AI/composer.json', 'Modules/AI/AIProviders/public/index.php', 'Modules/Gateways/public/run.php',
        'public/.env', 'public/a.sql', 'public/site.zip', 'public/assets.zip', 'public/test.php', 'public/js/default/index.php', 'public/storage/shell.php', 'public/storage/apple-login/2026-01-01-a.txt', 'public/routes.json',
        'public/web.config', 'public/error_log', 'public/assets/back-end/AuthKey.p8', 'public/.well-known/admin/index.php',
        'A.PEM', 'x.P8', 'apple.Key', 'server.crt', 'id_rsa', 'id_ed25519.pub', 'prod.env', 'dump.mysql', 'dump.mysql.gz', 'dump.rdb', 'shop.wpress',
        'storage/app/public/x.php.jpg', 'storage/app/public/x.php74', 'storage/app/public/x.shtml', 'storage/app/public/x.cgi', 'storage/app/public/x.pl', 'storage/app/public/x.PY',
        'public/server.CRT', 'public/id_rsa', 'public/prod.env', 'public/a.mysql', 'public/a.pem', 'public/storage/x.php.jpg', 'public/storage/x.php74', 'public/storage/x.cgi', 'public/storage/x.shtml',
    ];

    /** Addresses without a file, in the application's hands: some begin with the name of a folder that is refused. */
    private const OF_THE_APPLICATION = [
        '', 'admin/dashboard', 'vendor/auth/login', 'vendor/products/list/all', 'api/v1/config', 'api/v3/seller/seller-info', 'product/a-product', 'install/step1', 'step1', 'update',
        'app/anything', 'storage/app/public/product/not-there.png', 'theme-assets/none.css', 'digital-product-download/12', 'login/admin',
    ];

    /** @var resource|null */
    private static $server = null;

    private static ?string $folder = null;

    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        if (is_file('/usr/sbin/apache2') && is_dir('/usr/lib/apache2/modules')) {
            self::startApache();
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
        if (self::$folder !== null) {
            exec('rm -rf ' . escapeshellarg(self::$folder));
            self::$folder = null;
        }
    }

    public function test_every_file_a_visitor_needs_is_served_from_the_folder_of_the_application(): void
    {
        $this->assertSame([], array_filter(self::SERVED, fn (string $path): bool => $this->isRefused(pointedAt: 'application', path: $path)));
    }

    public function test_every_file_a_visitor_needs_is_served_from_the_public_folder(): void
    {
        $this->assertSame([], array_filter($this->underPublic(self::SERVED), fn (string $path): bool => $this->isRefused(pointedAt: 'public', path: $path)));
    }

    public function test_what_is_no_page_of_the_shop_is_refused_from_the_folder_of_the_application(): void
    {
        $this->assertSame([], array_values(array_filter(self::REFUSED, fn (string $path): bool => !$this->isRefused(pointedAt: 'application', path: $path))));
    }

    public function test_what_is_no_page_of_the_shop_is_refused_from_the_public_folder(): void
    {
        $this->assertSame([], array_values(array_filter($this->underPublic(self::REFUSED), fn (string $path): bool => !$this->isRefused(pointedAt: 'public', path: $path))));
    }

    #[DataProvider('foldersADomainPointsAt')]
    public function test_an_address_without_a_file_reaches_the_application(string $pointedAt): void
    {
        $this->needsApache();

        foreach (self::OF_THE_APPLICATION as $path) {
            $answer = $this->ask(pointedAt: $pointedAt, path: $path);
            $this->assertSame([200, self::APPLICATION], [$answer['status'], $answer['body']], "/{$path}");
        }
        $this->assertSame([200, self::APPLICATION], array_values(array_intersect_key($this->ask(pointedAt: $pointedAt, path: 'index.php/admin/dashboard'), ['status' => 0, 'body' => 0])));
    }

    /** Some hosts allow a shop fewer kinds of rule than others, and one that is not allowed answers every address with an error. */
    #[DataProvider('foldersADomainPointsAt')]
    public function test_a_host_that_allows_no_rules_of_access_serves_the_shop_and_refuses_the_same(string $pointedAt): void
    {
        $this->needsApache();
        $of = fn (array $paths): array => $pointedAt === 'public' ? $this->underPublic($paths) : $paths;

        $this->assertSame([200, self::APPLICATION], array_values(array_intersect_key($this->ask(pointedAt: "{$pointedAt}.strict", path: ''), ['status' => 0, 'body' => 0])));
        foreach ($of(self::SERVED) as $path) {
            $this->assertSame(200, $this->ask(pointedAt: "{$pointedAt}.strict", path: $path)['status'], $path);
        }
        foreach ($of(self::REFUSED) as $path) {
            $this->assertContains($this->ask(pointedAt: "{$pointedAt}.strict", path: $path)['status'], [403, 404], $path);
        }
    }

    #[DataProvider('foldersADomainPointsAt')]
    public function test_the_words_of_the_shop_travel_compressed_and_pictures_as_they_are(string $pointedAt): void
    {
        $this->needsApache();
        $public = $pointedAt === 'public' ? '' : 'public/';

        foreach (['', $public . 'assets/front-end/css/theme.css?v=1', $public . 'assets/back-end/js/app.js', $public . 'json/admin/lang/en.json', $public . 'assets/installation/logo.svg'] as $path) {
            $this->assertSame('gzip', $this->ask(pointedAt: $pointedAt, path: $path, headers: ['Accept-Encoding: gzip'])['headers']['content-encoding'] ?? null, $path);
            $this->assertArrayNotHasKey('content-encoding', $this->ask(pointedAt: $pointedAt, path: $path)['headers'], $path);
        }
        $this->assertArrayNotHasKey('content-encoding', $this->ask(pointedAt: $pointedAt, path: $public . 'assets/back-end/img/placeholder/product.png', headers: ['Accept-Encoding: gzip'])['headers']);
    }

    #[DataProvider('foldersADomainPointsAt')]
    public function test_a_file_is_kept_for_a_year_only_under_an_address_that_names_its_version(string $pointedAt): void
    {
        $this->needsApache();
        $public = $pointedAt === 'public' ? '' : 'public/';
        $keeps = fn (string $path): ?string => $this->ask(pointedAt: $pointedAt, path: $path)['headers']['cache-control'] ?? null;

        $this->assertSame('public, max-age=31536000, immutable', $keeps($public . 'assets/front-end/css/theme.css?v=1767000000'));
        $this->assertSame('public, max-age=31536000, immutable', $keeps($public . 'assets/lavkoo/fonts/a.woff2?a=1&v=2'));
        $this->assertSame('public, max-age=3600', $keeps($public . 'assets/front-end/css/theme.css'));
        $this->assertSame('public, max-age=604800', $keeps($public . 'assets/back-end/img/placeholder/product.png'));
        $this->assertSame('no-cache', $keeps('firebase-messaging-sw.js?v=1'));

        foreach (['', 'admin/dashboard?v=1', 'api/v1/config?v=1', 'not-there.css?v=1', 'robots.txt?v=1'] as $path) {
            $this->assertNull($keeps($path), "/{$path}: what the application answers is not for the web server to keep");
        }
    }

    /** @return iterable<string, array{string}> */
    public static function foldersADomainPointsAt(): iterable
    {
        yield 'the folder of the application' => ['application'];
        yield 'public/' => ['public'];
    }

    /**
     * @param list<string> $paths
     * @return list<string>
     */
    private function underPublic(array $paths): array
    {
        return array_values(array_map(static fn (string $path): string => substr($path, 7), array_filter($paths, static fn (string $path): bool => str_starts_with($path, 'public/'))));
    }

    private function isRefused(string $pointedAt, string $path): bool
    {
        if (self::$server === null) {
            return $this->isRefusedByThePatterns(rules: $pointedAt === 'public' || str_starts_with($path, 'public/') ? 'public/.htaccess' : '.htaccess', path: $pointedAt === 'public' ? $path : preg_replace('~^public/~', '', $path));
        }

        $answer = $this->ask(pointedAt: $pointedAt, path: $path);
        if ($answer['status'] === 200) {
            $this->assertSame('the file ' . ($pointedAt === 'public' ? 'public/' : '') . $path, $answer['body']);
        }

        return in_array($answer['status'], [403, 404], true);
    }

    /** What the two kinds of rule in the file say of a file that is there. */
    private function isRefusedByThePatterns(string $rules, string $path): bool
    {
        $text = (string) file_get_contents(self::ROOT . '/' . $rules);
        preg_match_all('/<FilesMatch "([^"]+)">\s*Order allow,deny\s*Deny from all/', $text, $names);
        preg_match_all('/^\s*RewriteRule (\S+) - \[F,L]$/m', $text, $paths);
        $this->assertGreaterThan(1, count($names[1]));
        $this->assertGreaterThan(2, count($paths[1]));

        foreach ([[$names[1], basename($path)], [$paths[1], $path]] as [$patterns, $subject]) {
            foreach ($patterns as $pattern) {
                if (preg_match('~' . str_replace('~', '\~', $pattern) . '~', $subject) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private function needsApache(): void
    {
        if (self::$server === null) {
            $this->markTestSkipped('No Apache is installed here (/usr/sbin/apache2).');
        }
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function ask(string $pointedAt, string $path, array $headers = []): array
    {
        $context = stream_context_create(['http' => [
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10,
            'header' => array_merge(['Host: ' . $pointedAt . '.test', 'Connection: close'], $headers),
        ]]);
        $body = file_get_contents('http://127.0.0.1:' . self::$port . '/' . str_replace('~', '%7E', $path), false, $context);
        $answered = [];
        foreach (array_slice($http_response_header, 1) as $line) {
            [$name, $value] = explode(':', $line, 2);
            $answered[strtolower($name)] = trim($value);
        }

        return ['status' => (int) explode(' ', $http_response_header[0])[1], 'headers' => $answered, 'body' => rtrim((string) $body)];
    }

    private static function startApache(): void
    {
        self::$folder = sys_get_temp_dir() . '/shop-behind-apache-' . bin2hex(random_bytes(6));
        $site = self::$folder . '/site';
        foreach ([...self::SERVED, ...self::REFUSED] as $path) {
            @mkdir(dirname("{$site}/{$path}"), 0755, true);
            file_put_contents("{$site}/{$path}", str_pad("the file {$path}", self::PADDING));
        }
        foreach (['', 'public/'] as $under) {
            copy(self::ROOT . "/{$under}.htaccess", "{$site}/{$under}.htaccess");
            file_put_contents("{$site}/{$under}index.php", str_pad(self::APPLICATION, self::PADDING));
        }

        exec('cp -a ' . escapeshellarg($site) . ' ' . escapeshellarg(self::$folder . '/strict'));

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) explode(':', stream_socket_get_name($probe, false))[1];
        fclose($probe);

        $folder = self::$folder;
        $port = self::$port;
        $modules = '';
        foreach (['mpm_prefork', 'authz_core', 'authz_host', 'access_compat', 'alias', 'dir', 'mime', 'negotiation', 'rewrite', 'filter', 'deflate', 'headers'] as $module) {
            $modules .= "LoadModule {$module}_module /usr/lib/apache2/modules/mod_{$module}.so\n";
        }
        file_put_contents("{$folder}/httpd.conf", <<<CONF
            ServerRoot "{$folder}"
            ServerName localhost
            Listen 127.0.0.1:{$port}
            PidFile "{$folder}/apache.pid"
            Mutex file:{$folder}
            ErrorLog "{$folder}/apache.error"
            {$modules}
            StartServers 2
            User www-data
            Group www-data
            TypesConfig /etc/mime.types
            AddType text/html .php
            AcceptPathInfo On
            DirectoryIndex index.php
            <Directory "{$site}">
                Options FollowSymLinks
                AllowOverride All
                Require all granted
            </Directory>
            <Directory "{$folder}/strict">
                Options FollowSymLinks
                AllowOverride FileInfo Limit Options=All,MultiViews
                Require all granted
            </Directory>
            <VirtualHost 127.0.0.1:{$port}>
                ServerName application.test
                DocumentRoot "{$site}"
            </VirtualHost>
            <VirtualHost 127.0.0.1:{$port}>
                ServerName public.test
                DocumentRoot "{$site}/public"
            </VirtualHost>
            <VirtualHost 127.0.0.1:{$port}>
                ServerName application.strict.test
                DocumentRoot "{$folder}/strict"
            </VirtualHost>
            <VirtualHost 127.0.0.1:{$port}>
                ServerName public.strict.test
                DocumentRoot "{$folder}/strict/public"
            </VirtualHost>
            CONF);
        chmod($folder, 0755);

        // A session of its own: a stopping Apache ends its whole process group, and that would be this test's.
        self::$server = proc_open(['setsid', '/usr/sbin/apache2', '-d', $folder, '-f', "{$folder}/httpd.conf", '-DFOREGROUND'], [1 => ['file', "{$folder}/out", 'w'], 2 => ['file', "{$folder}/err", 'w']], $pipes);

        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (($connection = @fsockopen('127.0.0.1', $port, $code, $why, 1)) !== false) {
                fclose($connection);

                return;
            }
            usleep(100_000);
        }

        throw new \RuntimeException('Apache did not start: ' . file_get_contents("{$folder}/err") . @file_get_contents("{$folder}/apache.error"));
    }
}
