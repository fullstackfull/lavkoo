<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\MarketSelection;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformMarketOperationalSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * One market's operational settings, and the changing of one (GCC-20 level 2, L2-5).
 *
 * ONE market for both halves, named with `market` and validated by the selector. The SCOPE is a list of three keys and every key outside it is refused
 * with the list in the answer: none of the three moves money, opens or closes a market, publishes legal text or alters tax.
 */
class MarketSettingController extends Controller
{
    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformMarketOperationalSettings $settings,
        private readonly PlatformAdminActs $acts,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: "One market's operational settings, and what each is for",
        description: 'For ONE market (`market`, required; `all` is `422 one_market_only`). Every setting of the scope is answered whether or not it has ever been set, with `means` (what it is for), `limit` (the longest value it may hold), `set` (whether anybody has ever set it), the current `value`, and who last changed it and when. A setting nobody has set answers `set: false`; one an operator CLEARED answers `set: true` with a null value, because the two are different facts. The answer also carries, in its meta, the settings that are deliberately NOT in scope and why.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $selection = $this->oneMarket(request: $request);

        return PlatformAdminResponses::data(data: $this->settings->ofMarket(market: $selection->requested), meta: [
            'scope' => $selection->scope,
            'market' => $selection->requested,
            'generated_at' => PlatformAdminPresenter::timestamp(moment: now()),
            'settings_in_scope' => array_keys(PlatformMarketOperationalSettings::SETTINGS),
            'not_in_scope' => PlatformMarketOperationalSettings::NOT_IN_SCOPE,
        ]);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: "Change one operational setting of one market",
        description: 'For ONE market (`market`, required). The body is `setting` -- one of `support_telephone`, `delivery_window`, `order_note_template` -- and `value`, which may be null to CLEAR the setting. Any other key is `422 invalid_field` on `setting`, with the three in the answer; a value past that setting\'s own limit is `422 invalid_field` on `value`. **It moves no money, opens or closes no market, publishes no legal text and alters no tax**, which is why the act is of level 2 and not of the class above. The log is append-only: the answer carries `from` and `to`, and the audit line carries the setting and the ROW id rather than either value, as every line of this trail does.',
        idempotent: false,
    )]
    public function write(Request $request): JsonResponse
    {
        $market = $this->oneMarket(request: $request)->requested;
        $principal = PlatformAdminPrincipal::fromRequest(request: $request);
        $setting = PlatformAdminBody::text(request: $request, field: 'setting', limit: 64);
        $value = $this->valueOf(request: $request);

        return $this->acts->carryOut(request: $request, act: function () use ($principal, $market, $setting, $value): PlatformAdminAct {
            $changed = $this->settings->write(principal: $principal, market: $market, setting: $setting, value: $value);

            return new PlatformAdminAct(
                market: $market,
                answer: Arr::except($changed, ['replaces']),
                // The two rows of the log and neither value: what each one says is read there.
                before: ['change_id' => $changed['replaces']],
                after: ['change_id' => $changed['id']],
                detail: ['change_id' => $changed['id'], 'setting' => $changed['setting'], 'cleared' => $changed['to'] === null],
            );
        });
    }

    /**
     * The value to write: null clears the setting, and so does an empty string.
     *
     * An operator who clears a box means "there is no telephone number for this market", which is a decision worth recording, and a row with a null
     * value is how it is recorded. An absent `value` key means the same thing: there is nothing else it could mean on a route whose only other field
     * names which setting is being changed.
     */
    private function valueOf(Request $request): ?string
    {
        $given = $request->input('value');

        if ($given === null || $given === '') {
            return null;
        }

        return PlatformAdminBody::text(request: $request, field: 'value', limit: PlatformAdminBody::TEXT_LIMIT);
    }

    /** @throws PlatformAdminApiException */
    private function oneMarket(Request $request): MarketSelection
    {
        $selection = $this->selector->select(request: $request, principal: PlatformAdminPrincipal::fromRequest(request: $request));

        if ($selection->requested === MarketSelection::ALL) {
            throw PlatformAdminApiException::oneMarketOnly();
        }

        if (!$this->settings->isReady()) {
            throw PlatformAdminApiException::marketSettingsNotMigrated();
        }

        return $selection;
    }
}
