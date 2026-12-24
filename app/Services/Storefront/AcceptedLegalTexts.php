<?php

namespace App\Services\Storefront;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\Request;

/**
 * Which legal texts a request says its customer was shown and agreed to (GCC-11, J-15), in the one shape the receipt is written from.
 *
 * `accepted_documents` is a list, or a list written as one string: a form and a JSON body send the first, a query string the second, as JSON or as names with commas between.
 * An entry is what the page answered for its text ({@see StorefrontLegalPages::LEGAL_TEXT}): the type, the version shown, the storefront and the language. A client that knows
 * no version sends the bare name, and anything else is read as nothing.
 *
 * **A name may be the TYPE or the PAGE the client rendered**, and the mapping between them is the server's (`gcc.storefronts.legal.page_slugs`), never the client's. A client
 * that had to send `terms` would be keeping a second copy of that map, and the copy that drifts is always the client's: a page renamed here would leave every installed app
 * naming a type for a text it no longer shows. Only the types the configuration asks for are kept (`gcc.storefronts.legal.explicit_acceptance`, which ships EMPTY), so a client
 * naming a thousand invented ones names nothing.
 *
 * A payment through a gateway builds its order later, in a request of the gateway's own, so the list is kept with the payment ({@see toKeepWithAPayment()}), and the language
 * with it.
 */
#[Singleton]
final class AcceptedLegalTexts
{
    public const FIELD = 'accepted_documents';

    /** Longer than any version the platform names: a hash has 64 characters. What a client sends beyond it is cut, and so matches nothing. */
    private const LONGEST_VERSION = 80;

    /** @return list<array{type: string, version: ?string, storefront: ?string, locale: ?string}> one entry for each name, in the order they were sent */
    public function of(Request $request): array
    {
        $asked = self::typesThatNeedAcceptance();

        if ($asked === []) {
            return [];
        }

        $typeOfPage = $this->typeOfEachPage();
        $texts = [];

        foreach ($this->entriesIn($request->input(self::FIELD)) as $entry) {
            $entry = is_array($entry) ? $entry : ['type' => $entry];
            $name = strtolower((string) $this->word($entry['type'] ?? null));
            $type = $typeOfPage[$name] ?? $name;

            if (in_array($type, $asked, true)) {
                $storefront = $this->word($entry['storefront'] ?? null);
                $texts[] = [
                    'type' => $type,
                    'version' => $this->word($entry['version'] ?? null),
                    'storefront' => $storefront === null ? null : strtoupper($storefront),
                    'locale' => $this->word($entry['locale'] ?? null),
                ];
            }
        }

        return $texts;
    }

    /**
     * What a payment that starts now keeps, so that the order made of it later says what its customer was shown. Nothing when no acceptance is asked for or none was sent.
     *
     * @return array{accepted_documents?: list<array<string, ?string>>}
     */
    public function toKeepWithAPayment(Request $request): array
    {
        $readIn = strtolower(app()->getLocale());
        $texts = array_map(static fn (array $text): array => ['locale' => $text['locale'] ?? $readIn] + $text, $this->of($request));

        return $texts === [] ? [] : [self::FIELD => $texts];
    }

    /** @return list<string> */
    public static function typesThatNeedAcceptance(): array
    {
        $configured = array_map(static fn (mixed $type): string => strtolower(trim((string) $type)), (array) config('gcc.storefronts.legal.explicit_acceptance', []));

        return array_values(array_unique(array_filter($configured, static fn (string $type): bool => $type !== '')));
    }

    /** @return array<mixed> */
    private function entriesIn(mixed $sent): array
    {
        if (is_string($sent)) {
            $sent = json_decode($sent, associative: true) ?? explode(',', $sent);
        }

        return is_array($sent) ? $sent : [];
    }

    private function word(mixed $value): ?string
    {
        $word = is_scalar($value) ? mb_substr(trim(mb_scrub((string) $value)), 0, self::LONGEST_VERSION) : '';

        return $word === '' ? null : $word;
    }

    /** @return array<string, string> the server's own map read backwards: the document type each business page stands for */
    private function typeOfEachPage(): array
    {
        $types = [];

        foreach ((array) config('gcc.storefronts.legal.page_slugs', []) as $type => $slug) {
            $slug = strtolower(trim((string) $slug));
            $type = strtolower(trim((string) $type));

            if ($slug !== '' && $type !== '') {
                $types[$slug] = $type;
            }
        }

        return $types;
    }
}
