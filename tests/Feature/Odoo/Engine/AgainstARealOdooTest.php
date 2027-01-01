<?php

namespace Tests\Feature\Odoo\Engine;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\SalesChannels\Support\ChannelOperations;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The engine against the test Odoo of docs/odoo/lab/README.md, and against nothing else: it runs only where `ODOO_LAB_WHERE` names the file that `lab.sh where <release>`
 * wrote, and only if the address in it is this machine. It makes contacts and one order in the invented company.
 */
class AgainstARealOdooTest extends MeetsAnOdooTestCase
{
    protected function findTheOdoo(): array
    {
        $file = (string) getenv('ODOO_LAB_WHERE');
        if ($file === '') {
            $this->markTestSkipped('Needs the test Odoo of scripts/odoo-lab: ODOO_LAB_WHERE is not set.');
        }
        $lab = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('127.0.0.1', parse_url($lab['base_url'], PHP_URL_HOST));

        // The Odoo in memory steps aside for this one address.
        Http::swap(new HttpFactory());

        return $lab;
    }

    protected function connectToIt(): SalesChannelAccount
    {
        $user = $this->lab['users']['shop'];
        $account = $this->odooConnection(signedIn: false);
        $account->update([
            'settings' => ['base_url' => $this->lab['base_url'], 'database' => $this->lab['database'], 'login' => $user['login']],
            'capability_approvals' => [ChannelOperations::SCOPE_ODOO_BUSINESS => ['by' => 1, 'at' => '2027-07-01T00:00:00Z']],
        ]);
        app(ChannelCredentialStore::class)->save($account, ['api_key' => $user['key']]);
        app(OdooClient::class)->discover($account->fresh());

        return $account->fresh();
    }

    /** What is lost is the answer alone: the request reaches Odoo and Odoo acts. */
    protected function loseTheAnswerOf(string $method): void
    {
        $method = Str::afterLast($method, '.');
        Http::globalMiddleware(static fn (callable $next): callable => static function ($request, array $options) use ($next, $method) {
            $isIt = str_ends_with($request->getUri()->getPath(), '/' . $method) || str_contains((string) $request->getBody(), "<string>{$method}</string>");

            return $isIt
                ? $next($request, $options)->then(static fn () => throw new ConnectException('cURL error 28: Operation timed out', $request))
                : $next($request, $options);
        });
    }

    public function test_a_right_the_user_does_not_hold_is_told_as_one(): void
    {
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->findOrFail($this->scope->accountId);

        $this->assertFalse(app(OdooClient::class)->mayDo($account, 'res.groups', 'write', (int) $this->lab['release'])->value);
    }
}
