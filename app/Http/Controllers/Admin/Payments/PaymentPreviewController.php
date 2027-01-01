<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Requests\Admin\Payments\PreviewRequest;
use App\Services\Payments\Panel\AccountsInSight;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PreviewOfPaying;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\WordsOfAChange;
use Illuminate\Contracts\View\View;

/** What a customer would be offered. No provider is called and no payment is started. */
class PaymentPreviewController extends PaymentPanelController
{
    public function __construct(
        SettingsDesk $desk,
        MarketsOfTheShop $markets,
        WordsOfAChange $words,
        private readonly PreviewOfPaying $preview,
        private readonly GatewayOverview $overview,
        private readonly AccountsInSight $sight,
    ) {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function __invoke(PreviewRequest $request): View
    {
        $draft = $this->desk->draft();
        $market = $request->market() ?? abort(404);
        $content = $request->isOfTheDraft() ? $draft->content : $draft->inForce->content;

        return $this->page(view: 'preview', draft: $draft, data: [
            'market' => $market,
            'context' => $request->context(),
            'basket' => $request->basket(),
            'isOfTheDraft' => $request->isOfTheDraft(),
            'companies' => collect($this->markets->seen())->whereNotNull('companyId')->pluck('companyName', 'companyId')->all(),
            'currencies' => $this->markets->currencies(),
            'preview' => $this->preview->of(content: $content, context: $request->context()),
            'accounts' => $this->sight->all(content: $content),
            'content' => $content,
            'overview' => $this->overview,
            'waiting' => array_values(array_filter($this->overview->waitToBeMoved(content: $content), static fn (array $one): bool => $one['market'] === $market->key)),
        ]);
    }
}
