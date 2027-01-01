<?php

namespace App\Services\Markets\Drafts;

use App\Enums\Markets\CustomerEmail;
use App\Models\Market;
use App\Services\Address\AddressImporter;
use App\Services\Address\AddressSchema;
use App\Services\Markets\CustomerEmailRule;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Markets\ShippedMarkets;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Lays the markets of the draft file into the register, after saying what that would change.
 *
 * It opens nothing: a market it adds has no lifecycle record, which is a draft. A market that is there keeps every word a person wrote about it and is given
 * only what is empty, and only while it is a draft. One that was marked ready, opened, stopped or retired is left exactly as it is, and so is every market the
 * configuration describes. Running it twice is therefore running it once.
 */
final class MarketDrafts
{
    public const ADDED = 'added';

    public const COMPLETED = 'completed';

    public const STAYS = 'stays';

    private const LOCK = 'markets.drafts.are_laid';

    private const SECONDS_IT_MAY_TAKE = 120;

    public function __construct(
        private readonly MarketDraftFile $file,
        private readonly MarketRegister $register,
        private readonly MarketRegisterWriter $writer,
        private readonly ShippedMarkets $shipped,
        private readonly StorefrontLifecycle $lifecycle,
        private readonly AddressImporter $places,
        private readonly CustomerEmailRule $customerEmail,
    ) {
    }

    /**
     * What laying the drafts would do, market by market. It writes nothing.
     *
     * @return list<array{code: string, name: string, what: string, why: ?string, state: ?string, draft: array<string, mixed>, given: array<string, mixed>, differences: array<string, array{here: mixed, draft: mixed}>, places: array{regions: int, cities: int}, customer_email: ?CustomerEmail, notes: list<string>}>
     */
    public function plan(): array
    {
        return array_map(fn (string $code): array => $this->planOf(code: $code), array_map(strval(...), array_keys($this->file->all())));
    }

    /**
     * @return list<array<string, mixed>> the plan that was carried out
     * @throws InvalidArgumentException with the reason, when nothing may be written
     */
    public function lay(string $by): array
    {
        $done = Cache::lock(self::LOCK, self::SECONDS_IT_MAY_TAKE)->get(function () use ($by): array {
            $plan = $this->plan();

            foreach ($plan as $market) {
                match ($market['what']) {
                    self::ADDED => $this->writer->add(attributes: $market['draft'], by: $by),
                    self::COMPLETED => $market['given'] === [] ? null : $this->writer->change(code: $market['code'], changes: $market['given'], by: $by),
                    default => null,
                };

                if ($market['customer_email'] !== null) {
                    $this->customerEmail->decide(storefront: $market['code'], rule: $market['customer_email'], by: $by);
                }

                if (array_sum($market['places']) > 0) {
                    $files = $this->file->placesOf($market['code']);
                    $this->places->import(regionsPath: $files['regions'], citiesPath: $files['cities'], apply: true);
                }
            }

            return $plan;
        });

        return is_array($done) ? $done : throw new InvalidArgumentException('The drafts are being laid by somebody else at this moment.');
    }

    /** What a field of a draft is called on the page. */
    public static function nameOfField(string $field): string
    {
        return match ($field) {
            'country' => translate('market_field_country'),
            'path' => translate('market_field_path'),
            'currency' => translate('market_field_currency'),
            'decimals' => translate('market_field_decimals'),
            'name' => translate('market_field_name'),
            'names' => translate('market_field_names'),
            'timezone' => translate('market_field_timezone'),
            'default_language' => translate('market_field_default_language'),
            'languages' => translate('market_field_languages'),
            'phone' => translate('market_field_phone'),
            'postal_code_pattern' => translate('market_field_postal_code_pattern'),
            'address_places' => translate('market_field_address_places'),
            default => $field,
        };
    }

    /** @return array<string, mixed> */
    private function planOf(string $code): array
    {
        $draft = $this->file->attributesOf($code);
        $row = $this->register->rows()->keyBy('code')->get($code);
        $state = $row === null ? null : $this->lifecycle->statusOf($code)['state'];
        $why = $this->whyItStays(code: $code, draft: $draft, row: $row, state: $state);
        $given = $row === null || $why !== null ? [] : $this->whatIsEmptyIn(row: $row, draft: $draft);
        $places = $why === null ? $this->placesToAdd($code) : ['regions' => 0, 'cities' => 0];

        $customerEmail = $why === null && $this->customerEmail->of($code) === null ? $this->file->customerEmailOf($code) : null;

        return [
            'code' => $code,
            'name' => $this->file->nameOf($code),
            'what' => match (true) {
                $why !== null => self::STAYS,
                $row === null => self::ADDED,
                $given !== [] || array_sum($places) > 0 || $customerEmail !== null => self::COMPLETED,
                default => self::STAYS,
            },
            'why' => $why,
            'state' => $state,
            'draft' => $draft,
            'given' => $given,
            'differences' => $row === null ? [] : $this->differencesOf(row: $row, draft: array_diff_key($draft, $given)),
            'places' => $places,
            'customer_email' => $customerEmail,
            'notes' => $this->file->notesOf($code),
        ];
    }

    /** @param array<string, mixed> $draft */
    private function whyItStays(string $code, array $draft, ?Market $row, ?string $state): ?string
    {
        return match (true) {
            isset($this->shipped->all()[$code]) => 'described_by_the_configuration',
            $row === null && $this->aSecondNameFor(draft: $draft) => 'its_path_is_taken',
            $row === null => null,
            $row->isRetired() => 'retired',
            $state !== StorefrontLifecycle::DRAFT => 'past_being_a_draft',
            default => null,
        };
    }

    /** @param array<string, mixed> $draft */
    private function aSecondNameFor(array $draft): bool
    {
        return in_array($draft['path'] ?? null, $this->register->rows()->pluck('path')->all(), true);
    }

    /**
     * @param array<string, mixed> $draft
     * @return array<string, mixed>
     */
    private function whatIsEmptyIn(Market $row, array $draft): array
    {
        return array_filter($draft, static fn (mixed $value, string $field): bool => $value !== null && in_array($row->{$field}, [null, '', []], true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param array<string, mixed> $draft
     * @return array<string, array{here: mixed, draft: mixed}> where a person decided otherwise than the draft: their word stays
     */
    private function differencesOf(Market $row, array $draft): array
    {
        $differences = [];

        foreach ($draft as $field => $value) {
            if ($row->{$field} != $value) {
                $differences[$field] = ['here' => $row->{$field}, 'draft' => $value];
            }
        }

        return $differences;
    }

    /** @return array{regions: int, cities: int} the governorates and cities of the market the master lists do not hold yet */
    private function placesToAdd(string $code): array
    {
        $files = $this->file->placesOf($code);

        if ($files === null || !AddressSchema::mastersReady()) {
            return ['regions' => 0, 'cities' => 0];
        }

        $report = $this->places->import(regionsPath: $files['regions'], citiesPath: $files['cities'], apply: false);

        return ['regions' => $report['regions']['created'], 'cities' => $report['cities']['created']];
    }
}
