<?php

namespace Tests\Feature\Security;

use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityCheck;
use App\Services\Fulfillment\Readiness\Staging\EnvironmentAudit;
use FilesystemIterator;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * What stands under `public/` is handed to whoever asks for its address, and a shop served from the application's own folder hands out more. So no file there
 * is a private key, and the web server's own rules refuse one that is put there by hand.
 *
 * Two copies of one stood there until 2026-12-24. A release adds and changes files and never deletes one, so on a server that already has them they stay until
 * somebody removes them, and the readiness check of the server says so.
 */
class NoPrivateKeyIsServedToAVisitorTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** A key is a page of text at most: what is larger is a picture, a font or a library, some of which carry the words of a key's first line. */
    private const LARGEST_KEY = 16384;

    public function test_no_file_of_the_served_folder_is_a_private_key(): void
    {
        $read = 0;
        $keys = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT . '/public', FilesystemIterator::SKIP_DOTS));
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->isLink() || !$file->isFile() || $file->getSize() > self::LARGEST_KEY) {
                continue;
            }
            $read++;
            if (preg_match('/^\s*-----BEGIN [A-Z ]*PRIVATE KEY-----/', (string) file_get_contents($file->getPathname())) === 1) {
                $keys[] = $files->getSubPathname();
            }
        }

        $this->assertGreaterThan(500, $read);
        $this->assertSame([], $keys, 'keep a key outside the folder that is served');
    }

    public function test_the_readiness_check_of_a_server_names_a_key_that_an_older_release_left_there(): void
    {
        $served = storage_path('framework/testing/served-' . getmypid());
        File::ensureDirectoryExists($served . '/assets/back-end');
        app()->usePublicPath($served);
        $says = static fn (): CompatibilityCheck => collect((new EnvironmentAudit())->checks())->firstOrFail(static fn (CompatibilityCheck $check): bool => $check->name === 'private key files under public/');

        try {
            File::put($served . '/assets/back-end/readme.txt', 'nothing');
            $this->assertSame(CompatibilityCheck::PASS, $says()->status);

            foreach (['Apple-AuthKey.p8', 'Apple-AuthKey (copy).txt'] as $already => $name) {
                File::put($served . '/assets/back-end/' . $name, '-----BEGIN ' . "PRIVATE KEY-----
");
                $this->assertSame(CompatibilityCheck::WARN, $says()->status);
                $this->assertStringStartsWith($already + 1 . ' private key file(s)', $says()->detail);
            }
        } finally {
            File::deleteDirectory($served);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function rulesOfTheWebServer(): iterable
    {
        yield 'served from public/' => ['public/.htaccess'];
        yield 'served from the application\'s own folder' => ['.htaccess'];
    }

    #[DataProvider('rulesOfTheWebServer')]
    public function test_the_web_server_refuses_a_key_and_the_environment_file_and_nothing_else(string $rules): void
    {
        preg_match('/<FilesMatch "([^"]+)">\s*Order allow,deny\s*Deny from all\s*<\/FilesMatch>/', (string) file_get_contents(self::ROOT . '/' . $rules), $match);
        $isRefused = static fn (string $name): bool => preg_match('~' . $match[1] . '~', $name) === 1;

        $this->assertSame([], array_filter(['.env', '.env.tmp', 'AuthKey.p8', 'server.pem', 'store.p12', 'store.pfx', 'id.key', 'Apple-AuthKey (copy).txt'], static fn (string $name): bool => !$isRefused($name)));
        $this->assertSame([], array_filter(['index.php', 'app.js', 'keyboard.js', 'key.svg', 'logo.png', 'robots.txt', 'p8.css', 'sitemap.xml'], $isRefused));
    }
}
