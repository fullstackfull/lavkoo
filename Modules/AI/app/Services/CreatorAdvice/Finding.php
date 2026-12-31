<?php

namespace Modules\AI\app\Services\CreatorAdvice;

/** One suggestion about the page of a person: what it says, the figures it rests on, and the form in which somebody may do it. It does nothing itself. */
final readonly class Finding
{
    /** The kinds, the most pressing first. */
    public const UNUSUAL = 'unusual';
    public const FALLING = 'falling';
    public const CAMPAIGN = 'campaign';
    public const PROFILE = 'profile';
    public const PRODUCTS = 'products';
    public const AUDIENCE = 'audience';
    public const SETS = 'sets';
    public const TOGETHER = 'together';

    public const KINDS = [self::UNUSUAL, self::FALLING, self::CAMPAIGN, self::PROFILE, self::PRODUCTS, self::AUDIENCE, self::SETS, self::TOGETHER];

    /** The forms a suggestion may lead to. */
    public const TO_GOODS = 'goods';
    public const TO_PAGE = 'page';
    public const TO_LINKS = 'links';
    public const TO_COUPON = 'coupon';

    /**
     * @param array<string, int|string> $figures what is counted => the count, or in words that it is too small to be told
     * @param list<int> $products those the form is opened with
     * @param int $id the coupon that is meant
     */
    public function __construct(
        public string $kind,
        public string $says,
        public string $why,
        public array $figures,
        public string $about = '',
        public ?string $to = null,
        public array $products = [],
        public int $id = 0,
        public bool $isForTheShopAlone = false,
    ) {
    }

    public static function kindInWords(string $kind): string
    {
        return match ($kind) {
            self::UNUSUAL => translate('advice_kind_unusual'),
            self::FALLING => translate('advice_kind_falling'),
            self::CAMPAIGN => translate('advice_kind_campaign'),
            self::PROFILE => translate('advice_kind_profile'),
            self::PRODUCTS => translate('advice_kind_products'),
            self::AUDIENCE => translate('advice_kind_audience'),
            self::SETS => translate('advice_kind_sets'),
            self::TOGETHER => translate('advice_kind_together'),
        };
    }

    public function button(): ?string
    {
        return match ($this->to) {
            self::TO_GOODS => $this->products === [] ? translate('open_the_products') : translate('put_it_into_a_new_list'),
            self::TO_PAGE => translate('open_the_page_to_change_it'),
            self::TO_LINKS => translate('open_the_links'),
            self::TO_COUPON => translate('open_the_coupon'),
            default => null,
        };
    }

    /** @return array<string, string> what the form of a new list is opened with, and nothing is kept before it is saved there */
    public function asked(): array
    {
        return $this->products === [] ? [] : ['add' => implode(',', $this->products), 'kind' => $this->kind === self::SETS ? 'set' : 'picks'];
    }

    /** In plain words, for whoever words it anew. */
    public function inWords(): string
    {
        $figures = implode(', ', array_map(static fn (string $name, int|string $figure): string => "$name: $figure", array_keys($this->figures), $this->figures));

        return trim("$this->says" . ($this->about === '' ? '' : " ($this->about)") . ". $this->why" . ($figures === '' ? '' : " [$figures]"));
    }
}
