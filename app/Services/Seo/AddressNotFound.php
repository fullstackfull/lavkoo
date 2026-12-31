<?php

namespace App\Services\Seo;

use App\Models\ErrorLogs;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * The broken-link log an operator reads, and the redirect they write on a line of it (A1-V2).
 *
 * The platform has an admin screen for this -- SEO settings, Error Logs: every address that was asked for and not found, how often, and a
 * field to send it somewhere. `ErrorLogsController` lists the rows and saves the redirect, `ErrorLogsRepository` reads and writes them, the
 * table has been there since 2024, and NOTHING EVER WROTE A ROW. The only writer was `App\Exceptions\Handler::render`, and that class stopped
 * being the application's exception handler when the project moved to a `bootstrap/app.php` of its own: Laravel builds
 * `Illuminate\Foundation\Exceptions\Handler` and never looks at `app/Exceptions/Handler.php`, so the screen was permanently empty and the
 * redirect field could never fire. This is that path, wired where the handler is actually configured, with the dead class and its trait
 * removed so there is one place and not two.
 *
 * **It ships OFF** (`gcc.not_found.recorded`, and the switch on that screen), because switching it on is a change an operator makes to a live shop and not a change a
 * deployment makes for them: it starts one row per address that is asked for and not found -- a scanner sweeping a site writes many -- and
 * it makes the redirect field on that screen real. With it off nothing is written and nothing is redirected, which is where every
 * installation is today.
 *
 * **A 404 belongs to the market it was asked in.** `ServeStorefrontPathPrefix` rebuilds the request at the path behind the market's segment
 * before routing, so `/kw/offers` reaches here as `/offers`: the address alone cannot say which shop was being browsed, and one row read by
 * six markets would have counted every shop's broken link together and applied one market's redirect to all of them -- with a 301, which is
 * the harm `redirects` was given a market to prevent, through the platform's OTHER redirect path.
 *
 * It must never turn a 404 into a 500, which is why the table is checked for and the market is read without binding anything.
 */
#[Singleton]
final class AddressNotFound
{
    /** The switch on the screen of the addresses. Until somebody uses it the configuration stands. */
    public const SETTING = 'addresses_not_found_recorded';

    private const TABLE = 'error_logs';

    private const A_PERMANENT_REDIRECT = 301;

    /**
     * Addresses that are never recorded, as this platform has always listed them: a missing asset, a browser's favicon and the two paths
     * its own scripts ask for when they have nothing to ask for are deployment facts, not broken links an operator redirects.
     *
     * A MACHINE path's 404 is recorded, which is a choice rather than an oversight: this list is the platform's own and unchanged, and an
     * API or panel address answering 404 is a broken link somebody is following. Logging only visitor pages -- the list
     * `StorefrontPathPrefix::NOT_A_VISITOR_PAGE` already keeps -- would be a different feature from the one this screen offers, and the
     * screen an operator deletes rows from is where that is decided.
     */
    private const NEVER_RECORDED = ['storage/', 'public/', 'vendor/', 'resources/', 'favicon.ico', 'undefined', 'new-notification', self::OF_THE_PLATFORM_APP];

    /** The programming interface of the platform's own app. While it is switched off it answers as an address that is not there, and reads nothing to say so. */
    private const OF_THE_PLATFORM_APP = 'api/platform-admin/';

    /**
     * What a scanner asks every shop on the internet for: the doors of other programs, and the files somebody forgot. Nobody follows a link to them. An
     * address that only ends in `.php` stays, because that is what the pages of the shop before this one were called.
     */
    private const ASKED_BY_A_SCANNER = '~(^|/)(\.(?!well-known/)|wp-|wordpress|xmlrpc\.php|phpmyadmin|pma/|phpunit|phpinfo|eval-stdin|cgi-bin|adminer|actuator|_ignition|telescope/|solr/|owa/|boaform|hnap1|autodiscover|shell|config\.(php|json|ya?ml))'
        . '|\.(env|sql|bak|old|swp|log|ini|zip|rar|7z|tar|t?gz|aspx?|jsp|cgi)$|\.\./|[<>\x00-\x1f]~i';

    private ?bool $tableIsThere = null;

    public function __construct(private readonly StorefrontMarketRows $rows)
    {
    }

    /** Asked while an unknown address is being answered, and that answer is given by a shop whose database is not there as well. */
    public function isRecorded(): bool
    {
        return (bool) (rescue(static fn (): mixed => getWebConfig(name: self::SETTING), report: false) ?? config('gcc.not_found.recorded'));
    }

    /**
     * The answer this 404 is given instead of the platform's own, or null to let the platform answer it exactly as it does today.
     *
     * A row is recorded first and the redirect is read from it, as this feature was written: the row an operator redirects is the row they
     * saw on the screen, and the count beside it is why they chose that address.
     */
    public function answer(Request $request, int $statusCode): ?RedirectResponse
    {
        if (!$this->isWorthRecording(path: $request->path()) || !$this->isRecorded() || !$this->tableIsThere()) {
            return null;
        }

        $address = $this->record(request: $request, statusCode: $statusCode);
        $sendThemTo = (string) ($address->redirect_url ?? '');

        return $sendThemTo === ''
            ? null
            : redirect(to: $sendThemTo, status: (int) ($address->redirect_status ?: self::A_PERMANENT_REDIRECT));
    }

    /**
     * Records the hit and answers the row it was counted on.
     *
     * Three reads of one table, each of which has to know the market, and any one of them left out keeps the fault: the row is LOOKED UP in
     * the market, so `/offers` not found in Kuwait is a row of its own rather than Saudi Arabia's; the hit is counted on THAT ROW BY ITS KEY,
     * because an `increment()` on a WHERE that names only the address moves every market's count at once; and a new row is STAMPED with the
     * market, which is what lets the lookup find it again instead of writing a second row on the next hit. While storefronts are off, or
     * before the column exists, all three are the queries this platform has always made.
     */
    private function record(Request $request, int $statusCode): ErrorLogs
    {
        $market = $this->marketItWasAskedIn(request: $request);
        // A carrier that can be given only an address has its secret in it, and what is written here is read on a page.
        $address = preg_replace('~(/fulfillment-webhooks/[^/?]+/)[^/?]+~', '$1***', $request->fullUrl());
        $recorded = $this->rows->narrow(ErrorLogs::query()->where('url', $address), self::TABLE, $market)->first();

        if ($recorded !== null) {
            ErrorLogs::whereKey($recorded->getKey())->increment('hit_counts');

            return $recorded;
        }

        $firstHit = [
            'status_code' => $statusCode,
            'url' => $address,
            'hit_counts' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $stamp = $this->rows->stampFor(self::TABLE, $market);

        if ($stamp !== null) {
            $firstHit[StorefrontMarketRows::COLUMN] = $stamp;
        }

        $this->makeRoomForOne();

        return ErrorLogs::create($firstHit);
    }

    /** An address somebody drew a redirect for is never the one that goes. */
    private function makeRoomForOne(): void
    {
        $tooMany = ErrorLogs::query()->count() + 1 - max(1, (int) config('gcc.not_found.most_kept'));

        if ($tooMany > 0) {
            ErrorLogs::whereKey(
                ErrorLogs::query()->where(static fn (Builder $address) => $address->whereNull('redirect_url')->orWhere('redirect_url', ''))
                    ->oldest('updated_at')->oldest('id')->limit($tooMany)->pluck('id')->all(),
            )->delete();
        }
    }

    /**
     * The market this address was asked in, read from the REQUEST and not from a bound storefront.
     *
     * A path that matches no route never enters the `web` or `api` group, so nothing has resolved a storefront by the time a 404 is
     * rendered: a reader that asked only what was bound would answer the DEFAULT market for a visitor of every market, and the narrowing would be
     * inert in exactly the way `StorefrontSeoRedirectTest` records against itself. The request is the one `ServeStorefrontPathPrefix`
     * rebuilt -- global, before routing -- so the market of `/kw/...` is on it, and an app's header and an explicit `?storefront=` are read
     * the way every other caller reads them.
     *
     * Asked only while the narrowing applies, so a dormant platform builds no resolver here at all. A market a visitor merely CHOSE, which
     * lives in the session, is read on a 404 from a matched route, where the session has been started, and not on one from an unmatched
     * path, where it has not: that visitor's 404 is recorded as the default storefront's, which is the answer this table gave every market
     * before it carried one.
     */
    private function marketItWasAskedIn(Request $request): ?string
    {
        return $this->rows->applies(self::TABLE)
            ? StorefrontResolver::fromConfig()->contextForRequest(request: $request)->storefront
            : null;
    }

    private function isWorthRecording(string $path): bool
    {
        foreach (self::NEVER_RECORDED as $never) {
            if (str_starts_with($path, $never)) {
                return false;
            }
        }

        return preg_match(self::ASKED_BY_A_SCANNER, rawurldecode($path)) !== 1;
    }

    /** An installation that turns this on before it has migrated must get its ordinary 404 page, not a 500. */
    private function tableIsThere(): bool
    {
        return $this->tableIsThere ??= Schema::hasTable(self::TABLE);
    }

    /** Every test builds its own database, so what this remembered about the previous one must not carry over. */
    public function forget(): void
    {
        $this->tableIsThere = null;
    }
}
