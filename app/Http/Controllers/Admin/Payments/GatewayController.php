<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Http\Requests\Admin\Payments\GatewaySectionRequest;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\GatewayEdits;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PageOfAGateway;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\WordsOfAChange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** One gateway, a section at a time. Every form writes into the draft of whoever sends it. */
class GatewayController extends PaymentPanelController
{
    public function __construct(
        SettingsDesk $desk,
        MarketsOfTheShop $markets,
        WordsOfAChange $words,
        private readonly GatewayOverview $overview,
        private readonly GatewayEdits $edits,
        private readonly PageOfAGateway $page,
    ) {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function show(Request $request, string $gateway): View
    {
        $description = $this->described(key: $gateway);
        $draft = $this->desk->draft();
        $sections = $this->page->sections(gateway: $description);
        $section = in_array($request->query('section'), $sections, true) ? $request->query('section') : $sections[0];

        return $this->page(view: 'show', draft: $draft, data: [
            'gateway' => $description,
            'row' => $this->overview->row(content: $draft->content, gateway: $description),
            'sections' => $sections,
            'section' => $section,
            'words' => $this->words,
        ] + $this->page->of(section: $section, gateway: $description, draft: $draft));
    }

    public function save(GatewaySectionRequest $request, string $gateway, string $section): RedirectResponse
    {
        $description = $this->described(key: $gateway);
        $rows = $request->rows();

        return $this->kept(edit: fn (SettingsContent $content): SettingsContent => match ($section) {
            'running' => $this->edits->namesAndRunning(content: $content, gateway: $description, rows: $rows),
            'accounts' => $this->edits->accountsOnAndOff(content: $content, gateway: $description, on: $rows),
            'markets' => $this->edits->markets(content: $content, gateway: $description, chosen: $rows),
            'currencies', 'channels' => $this->edits->conditions(content: $content, gateway: $description, rows: $rows),
            'another-currency' => $this->edits->anotherCurrency(content: $content, gateway: $description, account: (int) $rows['account'], market: $rows['market'], currency: $rows['currency']),
            'ways' => $this->edits->ways(content: $content, gateway: $description, rows: $rows),
            'another-way' => $this->edits->anotherWay(content: $content, gateway: $description, of: $rows['of'], kind: PaymentMethodKind::from($rows['kind']), programme: (string) $rows['programme'], plan: (string) $rows['plan']),
            'order' => $this->edits->placeInEachMarket(content: $content, gateway: $description, positions: $rows),
        });
    }

    private function described(string $key): GatewayDescription
    {
        return $this->overview->describe(key: $key) ?? abort(404);
    }
}
