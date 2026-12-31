<?php

namespace App\Services\Catalogue;

use App\Contracts\Repositories\ChattingRepositoryInterface;
use App\Events\ChattingEvent;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\User;
use App\Services\Marketplace\SellerMarketScope;
use App\User as GuardUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * What customers ask about a product. The question reaches whoever sells it in the inbox they already have; the answer of a seller waits until the shop
 * approved it, and only then the page of the product, the app and the asker read it. Who asked is told to nobody but the sellers of the product.
 */
final readonly class ProductQuestions
{
    public const SETTING = 'product_questions_status';
    public const LONGEST_QUESTION = 500;
    public const LONGEST_ANSWER = 2000;
    private const BY_THE_SHOP = 'admin';
    private const BY_A_SELLER = 'seller';

    public function __construct(
        private ChattingRepositoryInterface $inbox,
        private SellerMarketScope $markets,
    ) {
    }

    public function areOn(): bool
    {
        return (bool) getWebConfig(name: self::SETTING);
    }

    public function shownOf(int $productId, int $many, int $page = 1): LengthAwarePaginator
    {
        return ProductQuestion::query()->where(['product_id' => $productId, 'status' => ProductQuestion::SHOWN])->with('product.seller.shop')->latest('answered_at')->latest('id')->paginate(perPage: $many, page: $page);
    }

    /** @return array<string, mixed> what anybody may read of a question that is shown */
    public function told(ProductQuestion $question): array
    {
        return [
            'id' => $question->id,
            'question' => $question->question,
            'asked_at' => $question->created_at?->toIso8601String(),
            'answer' => (string) $question->answer,
            'answered_by' => $this->nameOfTheAnswerer(question: $question),
            'answered_at' => $question->answered_at?->toIso8601String(),
        ];
    }

    public function nameOfTheAnswerer(ProductQuestion $question): string
    {
        return (string) ($question->answered_by === self::BY_A_SELLER ? $question->product?->seller?->shop?->name : getInHouseShopConfig(key: 'name'));
    }

    public function ask(Product $product, User|GuardUser $customer, string $words): ProductQuestion
    {
        $question = ProductQuestion::query()->create(['product_id' => $product->id, 'customer_id' => $customer->id, 'question' => trim($words)]);
        $seller = $product->added_by === self::BY_A_SELLER ? $product->seller : null;
        $this->inbox->add(data: [
            'user_id' => $customer->id,
            'seller_id' => $seller?->id,
            'shop_id' => $seller?->shop?->id,
            'admin_id' => $seller === null ? 0 : null,
            'message' => $this->letter(product: $product, words: $question->question),
            'attachment' => json_encode([]),
            'sent_by_customer' => 1,
            'seen_by_customer' => 1,
            'seen_by_seller' => 0,
            'seen_by_admin' => $seller === null ? 0 : null,
            'notification_receiver' => $seller === null ? self::BY_THE_SHOP : self::BY_A_SELLER,
        ]);
        if ($seller !== null) {
            event(new ChattingEvent(key: 'message_from_customer', type: 'seller', userData: $seller, messageForm: $customer));
        }

        return $question;
    }

    /** @return Builder<ProductQuestion> of the products of one seller, in the markets this person works in */
    public function ofASeller(int $sellerId): Builder
    {
        return $this->markets->narrowByProduct(
            query: ProductQuestion::query()->whereHas('product', static fn (Builder $product): Builder => $product->ofSeller(sellerId: $sellerId)),
            sellerId: $sellerId,
        );
    }

    /** @return array<string, int> how many stand where */
    public function countsOf(Builder $questions): array
    {
        return (clone $questions)->toBase()->selectRaw('status, count(*) as many')->groupBy('status')->pluck('many', 'status')->map(static fn (mixed $many): int => (int) $many)->all() + array_fill_keys(ProductQuestion::STATUSES, 0);
    }

    public function answerOfASeller(ProductQuestion $question, int $sellerId, string $words): void
    {
        $question->update(['answer' => trim($words), 'answered_by' => self::BY_A_SELLER, 'answered_by_id' => $sellerId, 'answered_at' => now(), 'status' => ProductQuestion::ANSWERED]);
    }

    /** The shop approves an answer, its own or a seller's. Words the shop changed are the shop's. */
    public function show(ProductQuestion $question, int $adminId, string $words): void
    {
        $isNews = in_array($question->status, [ProductQuestion::WAITING, ProductQuestion::ANSWERED], true);
        $isTheirs = $question->answered_by === self::BY_A_SELLER && trim((string) $question->answer) === trim($words);
        $question->update(['status' => ProductQuestion::SHOWN] + ($isTheirs ? [] : ['answer' => trim($words), 'answered_by' => self::BY_THE_SHOP, 'answered_by_id' => $adminId, 'answered_at' => now()]));

        if ($isNews && $question->customer && $question->product) {
            $this->tellTheAsker(question: $question);
        }
    }

    public function hide(ProductQuestion $question): void
    {
        $question->update(['status' => ProductQuestion::HIDDEN]);
    }

    private function tellTheAsker(ProductQuestion $question): void
    {
        $seller = $question->answered_by === self::BY_A_SELLER ? $question->product->seller : null;
        $this->inbox->add(data: [
            'user_id' => $question->customer_id,
            'seller_id' => $seller?->id,
            'shop_id' => $seller?->shop?->id,
            'admin_id' => $seller === null ? 0 : null,
            'message' => $this->letter(product: $question->product, words: $question->question . "\n\n" . $question->answer),
            'attachment' => json_encode([]),
            ...($seller === null ? ['sent_by_admin' => 1, 'seen_by_admin' => 1] : ['sent_by_seller' => 1, 'seen_by_seller' => 1]),
            'seen_by_customer' => 0,
            'notification_receiver' => 'customer',
        ]);
        event(new ChattingEvent(
            key: $seller === null ? 'message_from_admin' : 'message_from_seller',
            type: 'customer',
            userData: $question->customer,
            messageForm: $seller ?? (object) ['f_name' => self::BY_THE_SHOP, 'shop' => (object) ['name' => getInHouseShopConfig(key: 'name')]],
        ));
    }

    private function letter(Product $product, string $words): string
    {
        return translate('a_question_about_a_product') . ': ' . $product->nameForItsReader() . "\n" . $words;
    }
}
