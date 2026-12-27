<?php

namespace Tests\Feature\SellerCenter;

use App\Contracts\Repositories\ChattingRepositoryInterface;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Http\Controllers\Admin\ChattingController as OfThePlatform;
use App\Http\Controllers\Vendor\ChattingController as OfASeller;
use App\Models\Chatting;
use App\Models\DeliveryMan;
use App\Models\Seller;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The newest conversation was with a rider or a customer whose account was deleted, and the page of all conversations was an error. */
class AConversationWithSomebodyWhoIsGoneDoesNotCloseThePageTest extends TestCase
{
    /** @return array<string, array{class-string, string}> */
    public static function pages(): array
    {
        return ['a seller and riders' => [OfASeller::class, 'delivery-man'], 'a seller and customers' => [OfASeller::class, 'customer'], 'the platform and riders' => [OfThePlatform::class, 'delivery-man'], 'the platform and customers' => [OfThePlatform::class, 'customer']];
    }

    #[DataProvider('pages')]
    public function test_the_page_opens_on_the_newest_conversation_with_somebody_who_is_there(string $controller, string $with): void
    {
        auth('seller')->setUser((new Seller())->forceFill(['id' => 1]));
        [$column, $relation, $person] = $with === 'customer' ? ['user_id', 'customer', new User()] : ['delivery_man_id', 'deliveryMan', new DeliveryMan()];
        $gone = (new Chatting())->forceFill(['id' => 9, $column => 90])->setRelation($relation, null);
        $here = (new Chatting())->forceFill(['id' => 8, $column => 80])->setRelation($relation, $person->forceFill(['id' => 80]));
        $chats = $this->mock(ChattingRepositoryInterface::class);
        $chats->shouldReceive('getListWhereNotNull')->andReturn(collect([$gone, $here]));
        $chats->shouldReceive('updateAllWhere')->andReturnTrue();
        $chats->shouldReceive('countUnreadMessages')->andReturn([]);
        $this->mock(ShopRepositoryInterface::class)->shouldReceive('getFirstWhere')->andReturn(new Shop());

        $page = app($controller)->index(new Request(), $with)->getData();

        self::assertSame([80, [8]], [$page['lastChatUser']->id, $page['allChattingUsers']->pluck('id')->all()]);
    }
}
