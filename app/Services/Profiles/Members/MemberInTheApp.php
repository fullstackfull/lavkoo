<?php

namespace App\Services\Profiles\Members;

use App\Models\Product;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileCoupon;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\ProfileStatement;
use App\Models\Profile\PublicProfile;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Profiles\BesideAProduct;
use App\Services\Profiles\Commission\CommissionFigures;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Commission\CommissionWords;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\ProfileCard;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileGoods;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSettingWords;
use App\Services\Profiles\SocialNetworks;
use Modules\AI\app\Services\CreatorAdvice\CreatorAdvice;
use Modules\AI\app\Services\CreatorAdvice\Finding;

/**
 * What the pages under /my-page show, as the app of the sellers reads it. Everything is asked of the services those pages ask, and it says no more than they do:
 * no customer, no order, and no figure so small that somebody could be told by it.
 */
class MemberInTheApp
{
    public function __construct(
        private readonly MemberDraft $draft,
        private readonly PageAsItWouldBe $would,
        private readonly PageChanges $changes,
        private readonly ProfileCard $cards,
        private readonly ProfileSettings $settings,
        private readonly ProfileLinks $links,
        private readonly CreditFigures $credit,
        private readonly CommissionStage $stage,
        private readonly CommissionFigures $commission,
        private readonly OwnAdvice $advice,
        private readonly SocialNetworks $networks,
        private readonly BesideAProduct $beside,
    ) {
    }

    /** @return array<string, mixed> the page as customers see it, where the changes are, what this person may write, and which parts of the app are on */
    public function page(MemberPrincipal $member): array
    {
        $content = $this->draft->contentOf($member);
        $written = $this->would->of($member->profile, $content);
        $card = $this->cards->of(profile: $this->would->of($member->profile, []));
        $mayBe = $this->cards->of(profile: $written);

        return [
            'page' => [
                ...array_intersect_key($card, array_flip(['name', 'initial', 'headline', 'about', 'type_name', 'avatar', 'cover', 'is_verified'])),
                'address' => $card['url'],
                'is_shown' => PublicProfile::query()->shown()->whereKey($member->profile->id)->exists(),
                'share' => $this->links->pageToShare($member->profile) === null ? null : ProfileLink::PAGE . '-0',
                'standing' => ProfileSettingWords::status($member->profile->status),
            ],
            'changes' => $this->whereTheChangesAre($member, $content),
            'parts' => $this->parts($member),
            'languages' => array_map(static fn (string $code): array => [
                'code' => $code,
                'name' => languageNameForItsReaders(code: $code, name: ucfirst(getLanguageName($code))),
                'language' => LanguageOfAFolder::of($code),
            ], ProfileForm::languages()),
            'words' => self::said($written, ['name', 'headline', 'about']),
            'name_is_needed' => $member->profile->shop_id === null,
            'pictures' => array_map(static fn (string $place): ?string => $written->getAttribute($place) ? $mayBe[$place] : null, array_combine(ProfileForm::PICTURES, ProfileForm::PICTURES)),
            'networks' => $this->networksOf($member, $written),
            'picture_most_mb' => getFileUploadMaxSize(),
        ];
    }

    /** @return array<string, mixed> what the shop is asked to change, one beside the other */
    public function changes(MemberPrincipal $member): array
    {
        $changes = $this->changes->of($member->profile, $this->draft->contentOf($member));

        return ['goods' => array_map(static fn (array $list): array => [
            'products' => array_map(static fn (array $line): array => ['name' => $line['product']->nameForItsReader(), 'picture' => self::pictureOf($line['product'])] + array_diff_key($line, ['product' => 0]), $list['products']),
            'gone' => array_map(static fn (Product $product): string => $product->nameForItsReader(), $list['gone']),
        ] + $list, $changes['goods'])] + $changes;
    }

    /** @return array<string, mixed> */
    public function look(MemberPrincipal $member): array
    {
        $now = $this->draft->contentOf($member)['look'] ?? $this->would->lookOf($member->profile);
        $keys = $this->draft->keysOfTheLook();

        return ['settings' => array_map(function (string $key, array $rule) use ($member, $now): array {
            $above = $this->settings->explain(key: $key, typeId: $member->profile->type_id);

            return [
                'key' => $key,
                'name' => ProfileSettingWords::name($key),
                'value' => $now[$key] ?? null,
                'as_the_shop_has_it' => ProfileSettingWords::answer($key, $above['value']),
            ] + ($rule['type'] === 'int' ? ['least' => $rule['min'], 'most' => $rule['max'], 'of_the_shop' => $above['value']] : [
                'choices' => array_map(static fn (string $choice): array => ['value' => $choice, 'name' => ProfileSettingWords::answer($key, $choice)], array_values(array_unique(array_filter([...$this->settings->choicesOf($key), $now[$key] ?? null])))),
            ]);
        }, array_keys($keys), $keys)];
    }

    /** @return array{days: int, findings: list<array<string, mixed>>} what the own figures suggest, each with the page of the app in which it is accepted */
    public function advice(MemberPrincipal $member): array
    {
        $findings = $this->advice->of($member);
        $goods = Product::query()->whereKey(array_merge(...array_map(static fn (Finding $one): array => $one->products, $findings)))->get()->keyBy('id');

        return [
            'days' => CreatorAdvice::DAYS,
            'findings' => array_map(static fn (Finding $one): array => [
                'kind' => $one->kind,
                'kind_name' => Finding::kindInWords($one->kind),
                'says' => $one->says,
                'about' => $one->about,
                'why' => $one->why,
                'figures' => array_map(static fn (string $name, int|string $figure): array => ['name' => $name, 'value' => is_int($figure) ? number_format($figure) : $figure], array_keys($one->figures), $one->figures),
                'opens' => $one->to,
                'button' => $one->button(),
                'list_kind' => $one->asked()['kind'] ?? null,
                'products' => $goods->only($one->products)->map(static fn (Product $product): array => ['id' => $product->id, 'name' => $product->nameForItsReader(), 'picture' => self::pictureOf($product)])->values()->all(),
            ], $findings),
        ];
    }

    /** @return array<string, mixed> */
    public function goods(MemberPrincipal $member): array
    {
        $shared = $this->links->allToShare($member->profile);
        $toShare = static fn (string $opens, int $id): ?string => isset($shared["$opens-$id"]) ? "$opens-$id" : null;

        return [
            'kinds' => [['value' => 'picks', 'name' => translate('profile_list_picks')], ['value' => 'routine', 'name' => translate('profile_list_routine')], ['value' => 'set', 'name' => translate('profile_list_set')]],
            'most_in_a_list' => ProfileGoods::MOST_IN_A_LIST,
            'beside' => ['may_be' => $this->beside->allowed(), 'largest' => pictureGuide('beside_product')->largest],
            'lists' => $this->would->listsOf($member->profile, $this->draft->contentOf($member))->map(fn (ProfileCollection $list): array => [
                'id' => $list->id,
                'share' => $toShare(ProfileLink::LIST, $list->id),
                'kind' => $list->kind,
                'heading' => $list->heading(),
                'is_shown' => $list->is_shown,
                'words' => self::said($list, ['title', 'intro']),
                'products' => $list->products->map(fn (Product $product): array => [
                    'id' => $product->id, 'name' => $product->nameForItsReader(), 'picture' => self::pictureOf($product), 'says' => $product->pivot->says, 'step' => $product->pivot->step, 'beside' => $this->beside->of($product),
                    'share' => $toShare(ProfileLink::PRODUCT, $product->id),
                ])->all(),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function links(MemberPrincipal $member, int $days): array
    {
        $figures = $this->credit->shownTo($member->profile, $days);
        $links = $member->profile->links()->get();
        $names = $this->links->namesOf($links);
        $choices = $this->links->areMadeByThem() ? $this->links->choicesOf($member->profile) : [];

        return [
            'days' => $days,
            'periods' => CreditFigures::PERIODS,
            'least' => $figures['least'],
            'since' => $figures['since']?->toDateString(),
            'orders' => self::figure($figures['orders']),
            'openings' => self::figure($figures['openings']),
            'sales' => array_map(static fn (array $sale): array => ['currency' => orderCurrencyCode(order: $sale), 'amount' => orderAmount(order: $sale, amount: $sale['amount'])], $figures['sales']),
            'links' => $links->map(fn (ProfileLink $link): array => [
                'id' => $link->id,
                'name' => $names[$link->id],
                'address' => $this->links->shortAddress($link),
                'is_active' => $link->is_active,
                'made_on' => $link->created_at->toDateString(),
                'openings' => self::figure($figures['links'][$link->id]['openings']),
                'orders' => self::figure($figures['links'][$link->id]['orders']),
            ])->all(),
            'coupons' => $member->profile->coupons()->with('coupon')->get()->whereNotNull('coupon')->map(static fn (ProfileCoupon $given): array => [
                'code' => $given->coupon->code,
                'valid_until' => $given->coupon->expire_date === null ? null : mb_substr((string) $given->coupon->expire_date, 0, 10),
                'orders' => self::figure($figures['coupons'][$given->coupon_id] ?? 'few'),
            ])->values()->all(),
            'choices' => array_map(static fn (string $kind, array $pages): array => [
                'name' => ProfileSettingWords::opens($kind),
                'pages' => array_map(static fn (string $choice, string $name): array => ['value' => $choice, 'name' => $name], array_keys($pages), $pages),
            ], array_keys($choices), $choices),
        ];
    }

    /** @return array<string, mixed> expected, approved and paid, each apart and each currency for itself; on trial nothing is owed, so nothing is approved or paid */
    public function earnings(MemberPrincipal $member): array
    {
        $isTrial = $this->commission->speaksOfATrial();
        $sums = CommissionFigures::byCurrency($this->commission->each($member->profile->id));
        $lines = $this->commission->linesOf($member->profile->id);

        return [
            'is_trial' => $isTrial,
            'sums' => $sums->map(static fn (array $sum, string $currency): array => ['currency' => $currency, 'expected' => $sum['expected'], 'approved' => $isTrial ? null : $sum['approved'], 'paid' => $isTrial ? null : $sum['paid']])->values()->all(),
            'page' => $lines->currentPage(),
            'last_page' => $lines->lastPage(),
            'lines' => array_map(static fn (ProfileCommissionLine $line): array => [
                'product' => $line->product?->nameForItsReader() ?? translate('a_product_that_is_gone'),
                'month' => $line->judged_at->format('Y-m'),
                'amount' => $line->left(),
                'currency' => $line->currency,
                'state' => CommissionWords::stateForThem($line->status),
                'is_approved' => $line->approved_at !== null,
                'is_lost' => $line->left() <= 0,
            ], $lines->items()),
            'payments' => $this->commission->paymentsTo($member->profile->id)->map(static fn (ProfileStatement $statement): array => [
                'reference' => $statement->reference, 'paid_on' => $statement->paid_on->toDateString(), 'amount' => $statement->to_pay, 'currency' => $statement->currency,
            ])->all(),
        ];
    }

    /** @return array<string, bool> */
    private function parts(MemberPrincipal $member): array
    {
        $asked = $this->networks->areOn() ? MemberPrincipal::ABILITIES : array_values(array_diff(MemberPrincipal::ABILITIES, ['networks']));

        return array_map($member->may(...), array_combine($asked, $asked))
            + ['links' => $this->links->areSeen(), 'new_links' => $this->links->areMadeByThem(), 'earnings' => $this->stage->isSeen(), 'advice' => app(CreatorAdvice::class)->isSeen()];
    }

    /** @return array{waits: bool, fields: list<array{network: string, name: string, address: ?string}>}|null the accounts this person may write, or nothing where that is not theirs */
    private function networksOf(MemberPrincipal $member, PublicProfile $written): ?array
    {
        return $member->may('networks') ? [
            'waits' => $this->networks->waitForTheShop(),
            'fields' => array_map(static fn (string $network): array => ['network' => $network, 'name' => SocialNetworks::called($network), 'address' => $written->networks[$network] ?? null], $this->networks->allowed()),
        ] : null;
    }

    /**
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    private function whereTheChangesAre(MemberPrincipal $member, array $content): array
    {
        $last = $this->draft->lastOf($member);

        return [
            'state' => $last?->state,
            'reason' => $last?->state === ProfileChangeRequest::SENT_BACK ? $last->reason : null,
            'sent_on' => $last?->sent_at?->toDateString(),
            'decided_on' => $last?->decided_at?->toDateString(),
            'is_locked' => $last?->state === ProfileChangeRequest::WAITING,
            'written' => array_map(ProfileSettingWords::ability(...), array_values(array_intersect(MemberPrincipal::ABILITIES, array_keys($content)))),
        ];
    }

    /**
     * @param list<string> $fields
     * @return array<string, array<string, ?string>> language => field => words
     */
    private static function said(PublicProfile|ProfileCollection $page, array $fields): array
    {
        $languages = ProfileForm::languages();

        return array_combine($languages, array_map(static fn (string $language): array => array_combine($fields, array_map(
            static fn (string $field): ?string => $language === $languages[0] ? $page->getAttribute($field) : $page->translations->where('locale', $language)->firstWhere('key', $field)?->value,
            $fields,
        )), $languages));
    }

    /** @return array{is: string, count: ?int} a figure, or why there is none: `few` for one too small to be told, `kept` for one that would tell it, `uncounted` where nobody counts */
    private static function figure(int|string|null $figure): array
    {
        return ['is' => is_int($figure) ? 'counted' : ($figure ?? 'uncounted'), 'count' => is_int($figure) ? $figure : null];
    }

    private static function pictureOf(Product $product): string
    {
        return getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product');
    }
}
