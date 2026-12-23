<?php

namespace Tests\Support;

use App\Models\CustomerMarketingConsent;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingSubject;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Testing\TestResponse;

/**
 * The boxes of the marketing question as a page draws them, what a browser and the app post for them, and the rows they have to become (A2-13).
 *
 * The home market is Kuwait, which is not the default one, so a row that says so took it from the shop. A test ticks e-mail and push and leaves
 * WhatsApp empty, so that a yes and a no are both read back.
 */
trait ReadsTheMarketingBoxes
{
    private const MARKET = 'KW';

    private const CHANNELS = [MarketingConsent::CHANNEL_EMAIL, MarketingConsent::CHANNEL_WHATSAPP, MarketingConsent::CHANNEL_PUSH];

    private const TICKED = [MarketingConsent::CHANNEL_EMAIL, MarketingConsent::CHANNEL_PUSH];

    private const GRANTED = CustomerMarketingConsent::DECISION_GRANTED;

    private const WITHDRAWN = CustomerMarketingConsent::DECISION_WITHDRAWN;

    protected function theShopAsksAboutItsChannels(): void
    {
        config([
            'marketing.consent.enabled' => true,
            'marketing.consent.ask_on_the_forms' => true,
            'marketing.consent.channels_on_the_forms' => self::CHANNELS,
            'marketing.consent.home_market' => self::MARKET,
        ]);
    }

    /**
     * The boxes the page drew, in the order it drew them.
     *
     * @param string $within the element whose fields the page posts: a form, unless a script of the page gathers them by hand
     *
     * @return array<string, array{field: string, unticked: string, ticked: bool, sentence: string}>
     */
    protected function boxesOn(TestResponse $page, string $within = '//form'): array
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $page->getContent(), LIBXML_NONET);
        $path = new DOMXPath($document);
        $boxes = [];

        foreach ($path->query($within . '//input[@type="checkbox"][starts-with(@name, "' . MarketingConsentChoice::FIELD_PREFIX . '")]') as $box) {
            /** @var DOMElement $box */
            $field = $box->getAttribute('name');
            $hidden = $path->query('preceding-sibling::input[@type="hidden"][@name="' . $field . '"]', $box);
            $this->assertCount(1, $hidden, "{$field} posts nothing when it is left empty, so a no is not an answer");
            $channel = substr($field, strlen(MarketingConsentChoice::FIELD_PREFIX));
            $this->assertArrayNotHasKey($channel, $boxes, "{$channel} is asked about twice");
            $boxes[$channel] = [
                'field' => $field,
                'unticked' => $hidden->item(0)->getAttribute('value'),
                'ticked' => $box->hasAttribute('checked'),
                'sentence' => trim((string) $path->evaluate('string(ancestor::label)', $box)),
            ];
        }

        return $boxes;
    }

    /**
     * What the browser posts for these boxes.
     *
     * @param array<string, array{field: string, unticked: string}> $boxes
     * @param list<string> $ticked
     *
     * @return array<string, string>
     */
    protected function answersOf(array $boxes, array $ticked): array
    {
        $answers = [];
        foreach ($boxes as $channel => $box) {
            $answers[$box['field']] = in_array($channel, $ticked, true) ? '1' : $box['unticked'];
        }

        return $answers;
    }

    /**
     * @param list<string> $ticked
     *
     * @return array<string, string>
     */
    protected function answersOfTheApp(array $ticked): array
    {
        $fields = app(MarketingConsentChoice::class)->apiAsk()['marketing_consent']['fields'];

        return array_map(static fn (string $channel): string => in_array($channel, $ticked, true) ? '1' : '0', array_flip($fields));
    }

    /** @param array<string, string>|null $sentences the words the page showed beside each box, or null for a form this server does not draw */
    protected function assertAnswersAreStored(User $customer, string $source, ?array $sentences): void
    {
        $rows = CustomerMarketingConsent::query()->where('subject_hash', MarketingSubject::forCustomer(customerId: (int) $customer->id))->get();

        foreach (self::CHANNELS as $channel) {
            $said = $rows->where('channel', $channel);
            $isTicked = in_array($channel, self::TICKED, true);
            $wordsOfTheYes = $isTicked && $sentences !== null;

            $this->assertEqualsCanonicalizing(MarketingConsent::PURPOSES, $said->pluck('purpose')->all(), "{$channel} answers for every purpose, once");
            $this->assertSame([$isTicked ? self::GRANTED : self::WITHDRAWN], $said->pluck('decision')->unique()->values()->all(), $channel);
            $this->assertSame([self::MARKET], $said->pluck('market')->unique()->values()->all(), $channel);
            $this->assertSame([$source], $said->pluck('source')->unique()->values()->all(), $channel);
            $this->assertSame([(int) $customer->id], $said->pluck('customer_id')->map(intval(...))->unique()->values()->all(), $channel);
            $this->assertSame(
                [$wordsOfTheYes ? MarketingConsentChoice::FIELD_PREFIX . $channel . ':en' : null],
                $said->pluck('text_version')->unique()->values()->all(),
                $channel,
            );
            $this->assertSame([$wordsOfTheYes ? hash('sha256', $sentences[$channel]) : null], $said->pluck('text_hash')->unique()->values()->all(), $channel);
        }
        $this->assertCount(count(self::CHANNELS) * count(MarketingConsent::PURPOSES), $rows);
    }
}
