<?php

namespace Tests\Unit\Security;

use App\Services\Security\JudgedConnection;
use App\Services\Security\OutboundUrlGuard;
use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

/** An address the server fetches for somebody else is judged in whatever form it is written, and the judged address is the one dialled. */
final class AnOutboundAddressIsJudgedInEveryFormAndDialledAsJudgedTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function innerAddresses(): array
    {
        $addresses = [
            '127.0.0.1', '10.1.2.3', '172.31.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '255.255.255.255',
            '::', '::1', '0:0:0:0:0:0:0:1', 'fe80::1', 'febf::1', 'fec0::1', 'fc00::1', 'fd00:ec2::254', 'ff02::1',
            '::ffff:127.0.0.1', '::ffff:7f00:1', '0:0:0:0:0:ffff:a9fe:a9fe', '::7f00:1', '64:ff9b::7f00:1', '64:ff9b:1::1', '2002:7f00:1::1', '2001::1', '2001:db8::1',
        ];

        return array_combine($addresses, array_map(static fn (string $address): array => [$address], $addresses));
    }

    #[DataProvider('innerAddresses')]
    public function test_an_inner_address_is_no_public_one(string $address): void
    {
        $this->assertFalse((new OutboundUrlGuard())->isPublicIp($address));
    }

    public function test_a_public_address_stays_one(): void
    {
        foreach (['1.1.1.1', '93.184.216.34', '172.32.0.1', '2606:4700:4700::1111', '2a00:1450:4001:80e::200e', '::ffff:1.1.1.1', '64:ff9b::1.1.1.1'] as $address) {
            $this->assertTrue((new OutboundUrlGuard())->isPublicIp($address), $address);
        }
    }

    public function test_one_inner_answer_among_public_ones_refuses_the_name(): void
    {
        $guard = new OutboundUrlGuard(resolver: static fn (): array => ['1.1.1.1', '::ffff:a00:1']);

        $this->assertSame('destination_is_private_or_reserved', $guard->check('https://shop.example/hook')['reason']);
        $this->assertFalse($guard->check('http://[::1]/')['allowed']);
        $this->assertTrue($guard->check('http://[2606:4700:4700::1111]/')['allowed']);
    }

    public function test_the_judged_addresses_are_the_ones_dialled(): void
    {
        $verdict = (new OutboundUrlGuard(resolver: static fn (): array => ['1.1.1.1', '2606:4700:4700::1111']))->check('https://shop.example/hook');

        $this->assertSame(['1.1.1.1', '2606:4700:4700::1111'], $verdict['ips']);
        $options = JudgedConnection::options(url: 'https://shop.example/hook', verdict: $verdict);
        $this->assertSame(['shop.example:443:1.1.1.1,[2606:4700:4700::1111]'], $options['curl'][CURLOPT_RESOLVE]);
        $this->assertFalse($options['allow_redirects']);
        $this->assertSame(
            ['shop.example.:8080:1.1.1.1', 'shop.example:8080:1.1.1.1'],
            JudgedConnection::options(url: 'http://shop.example.:8080/x', verdict: ['ips' => ['1.1.1.1']])['curl'][CURLOPT_RESOLVE],
        );
    }

    /** A server of our own on this machine: the name is known to nobody, so an answer proves that the given address was dialled. */
    public function test_a_real_fetch_goes_to_the_judged_address_and_stops_at_the_limit(): void
    {
        $router = tempnam(sys_get_temp_dir(), 'srv') . '.php';
        file_put_contents($router, '<?php if ($_SERVER["REQUEST_URI"] === "/small") { echo "small"; return; } for ($i = 0; $i < 400; $i++) { echo str_repeat("a", 65536); flush(); }');
        $port = random_int(20000, 40000);
        $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $router], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);

        try {
            for ($try = 0; $try < 50 && !@fsockopen('127.0.0.1', $port); $try++) {
                usleep(100000);
            }

            $fetch = static fn (string $path): string => (string) (new Client(['proxy' => '']))
                ->get("http://known-to-nobody.invalid:$port$path", JudgedConnection::options(url: "http://known-to-nobody.invalid:$port$path", verdict: ['ips' => ['127.0.0.1']], maxBytes: 100000))
                ->getBody();

            $this->assertSame('small', $fetch('/small'));

            $read = null;
            try {
                $read = $fetch('/large');
            } catch (Throwable $refusal) {
                $this->assertStringContainsString('larger than the limit', $refusal->getMessage() . $refusal->getPrevious()?->getMessage());
            }
            $this->assertNull($read);
        } finally {
            proc_terminate($server);
            proc_close($server);
            @unlink($router);
        }
    }
}
