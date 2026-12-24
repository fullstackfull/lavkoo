<?php

namespace Tests\Unit\Security;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Whoever this application speaks to is asked to prove who they are: no call out of it switches the check of the certificate off.
 *
 * A payment, a refund and a verification code are sent with the shop's credentials. Without the check they are handed to whoever answers at that address.
 */
final class NoCallOutSwitchesTheCertificateCheckOffTest extends TestCase
{
    /** They read the shop's own certificate, which may be the very thing that is broken, and send nothing of anybody's. */
    private const LOOKS_AT_THE_SHOPS_OWN_CERTIFICATE = [
        'app/Services/Monitoring/Checks/SslCheck.php',
        'app/Services/Monitoring/Checks/SyntheticCheck.php',
        'app/Services/Monitoring/Collectors/SslCollector.php',
    ];

    private const SWITCHES_IT_OFF = [
        '/CURLOPT_SSL_VERIFY(?:PEER|HOST)\s*(?:,|=>)\s*(?:0|false|null|[\'"]0?[\'"])\s*[,)\]]/i',
        '/withoutVerifying\s*\(/i',
        '/[\'"]verify(?:_peer|_peer_name)?[\'"]\s*=>\s*(?:0|false|null)\s*[,)\]]/i',
        '/[\'"]allow_self_signed[\'"]\s*=>\s*(?:1|true)/i',
    ];

    /** Fewer files than this means that the reader has stopped reading. */
    private const FEWEST_FILES = 2500;

    public function test_every_call_out_checks_the_certificate_of_whoever_answers(): void
    {
        $found = [];
        $read = 0;
        foreach (['app', 'Modules', 'config', 'routes', 'bootstrap'] as $folder) {
            foreach ($this->phpFilesOf($folder) as $file) {
                $read++;
                if ($this->switchesTheCheckOff($this->codeOf($file))) {
                    $found[] = substr($file, strlen($this->root()) + 1);
                }
            }
        }
        sort($found);

        $this->assertGreaterThan(self::FEWEST_FILES, $read);
        $this->assertSame(self::LOOKS_AT_THE_SHOPS_OWN_CERTIFICATE, $found, 'A call out of the application that does not check who answers hands over what it carries.');
    }

    public function test_every_way_of_switching_it_off_is_seen(): void
    {
        foreach ([
            'curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);',
            'curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);',
            '[CURLOPT_SSL_VERIFYPEER => 0, CURLOPT_URL => $url]',
            'Http::withoutVerifying()->get($url);',
            "Http::withOptions(['verify' => false])->get(\$url);",
            "stream_context_create(['ssl' => ['verify_peer' => false]]);",
            "['ssl' => ['allow_self_signed' => true]]",
        ] as $code) {
            $this->assertTrue($this->switchesTheCheckOff($code), $code);
        }

        foreach ([
            'curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);',
            'curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);',
            "Http::withOptions(['verify' => \$bundle])->get(\$url);",
            "['verify' => true]",
        ] as $code) {
            $this->assertFalse($this->switchesTheCheckOff($code), $code);
        }
    }

    private function switchesTheCheckOff(string $code): bool
    {
        foreach (self::SWITCHES_IT_OFF as $pattern) {
            if (preg_match($pattern, $code) === 1) {
                return true;
            }
        }

        return false;
    }

    /** The file without its comments, which may name what the code does not do. */
    private function codeOf(string $file): string
    {
        $code = '';
        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            $isComment = is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true);
            $code .= $isComment ? ' ' : (is_array($token) ? $token[1] : $token);
        }

        return $code;
    }

    /** @return iterable<string> */
    private function phpFilesOf(string $folder): iterable
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$this->root()}/{$folder}", FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
