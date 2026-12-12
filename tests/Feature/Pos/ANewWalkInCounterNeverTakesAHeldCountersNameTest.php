<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use App\Services\CartService;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * A counter opened for a customer who gave no name must not be a counter the cashier already has on hold.
 *
 * Four places named one: `'walk-in-customer-' . rand(10, 1000)` in `CartService::getNewCartId()`,
 * `Pos\TillCart::changeTheCounterCustomer()` and both panels' `POSController::index()`. That is 991 names, and a counter a cashier
 * puts on hold keeps its name in `SessionKey::CART_NAME` for the life of the session, so the k-th walk-in counter of a shift took a
 * name already in use with probability k/991 -- about one shift in four by the tenth hold, and a certainty before the fortieth.
 *
 * A collision was never cosmetic, because the name IS the cart: the lines live in the session under that key.
 *
 *   - Through `getNewCartId()` -- which is what opening a new tab (`openANewTab`), finishing a sale (`TillSaleWriter::place`),
 *     reaching the till with no cart (`ensureCartSession`) and picking a customer whose row has gone (`getCustomerInfo`) all call --
 *     `SessionKey::CURRENT_USER` was pointed at a HELD counter that already had lines, and the `in_array` guard in front of the push
 *     meant its name was not even added twice. So the cashier's new tab opened holding the previous customer's goods, that order
 *     left the hold list, and the next sale charged this customer for them.
 *   - Through `changeTheCounterCustomer()`, which hands the name to `POSService::UpdateSessionWhenCustomerChange()`, it is worse:
 *     that method renames the current counter by forgetting the old key and writing the lines under the new one, so a collision
 *     REPLACED the held counter's lines with the current counter's. The held order's goods were gone, with nothing to say they had
 *     been there.
 *
 * These statements do not wait for chance. They seed the session with EVERY name the old code could mint -- `walk-in-customer-10`
 * through `walk-in-customer-1000`, each one a held counter with a line on it -- so the old code cannot answer anything but a name
 * already in use, and the new one cannot answer any of them. Measured on the tree before the fix: both tills' new-tab statement and
 * both tills' change-customer statement are red, and the change-customer pair also loses the held counter's line.
 *
 * `CartService::aWalkInCounterNameNoHeldCounterHolds()` is the one owner now, and the number it answers is the first that no counter
 * of the session holds, counted from 1. Nothing reads that number -- every reader asks `Str::contains($cartName, 'walk-in-customer')`
 * -- and nothing displays it, the hold panel listing a running count, the time and the customer's name. The last statement is the
 * census that keeps it the one owner: a fifth site minting a counter name by chance would reopen the defect without failing any of
 * the statements above, because the odds would be back and the odds are what this was.
 */
final class ANewWalkInCounterNeverTakesAHeldCountersNameTest extends PosTillTestCase
{
    private const IN_HOUSE = 941;

    private const THE_SELLERS = 942;

    private const THE_CUSTOMER = 57;

    /** The counter whose lines are on the screen while the names below are on hold. */
    private const THE_CURRENT_COUNTER = 'walk-in-customer-10';

    /** @return array<string, array{0: string, 1: int}> */
    public static function theTwoTills(): array
    {
        return [
            'the admin till' => [self::ADMIN_TILL, self::IN_HOUSE],
            'the vendor till' => [self::VENDOR_TILL, self::THE_SELLERS],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelfProduct(id: self::IN_HOUSE, stock: 9, till: self::ADMIN_TILL);
        $this->shelfProduct(id: self::THE_SELLERS, stock: 9, till: self::VENDOR_TILL);

        DB::table('users')->insert([
            'id' => self::THE_CUSTOMER, 'f_name' => 'Rania', 'l_name' => 'Aziz', 'email' => 'rania@example.test', 'phone' => '911911',
        ]);
    }

    /** Every name `rand(10, 1000)` could answer. */
    private function everyNameTheOldCodeCouldMint(): array
    {
        return array_map(static fn (int $number): string => 'walk-in-customer-' . $number, range(10, 1000));
    }

    /**
     * A till mid-shift: every name the old code could mint is a counter on hold with one line of its own, and one of them is the
     * counter on the screen.
     *
     * @return array<string, mixed> the session the till is reached with
     */
    private function aTillWhoseHoldsUseEveryName(int $ownProduct): array
    {
        $names = $this->everyNameTheOldCodeCouldMint();
        $session = [SessionKey::CART_NAME => $names, SessionKey::CURRENT_USER => self::THE_CURRENT_COUNTER];
        foreach ($names as $name) {
            $session[$name] = [$this->aLineOf($ownProduct), 'add_to_cart_time' => now()];
        }

        return $session;
    }

    /** One line of a cart, in the shape `PosTillTestCase::givenCartAtTill()` writes and the counter reader reads. */
    private function aLineOf(int $productId): array
    {
        return [
            'id' => $productId,
            'name' => 'Product ' . $productId,
            'quantity' => 1,
            'price' => 100.0,
            'discount' => 0,
            'tax' => 0,
            'variant' => null,
            'variations' => [],
            'productType' => 'physical',
            'customerId' => 0,
            'customerOnHold' => true,
            'image' => null,
            'maximum_order_quantity' => 1000,
        ];
    }

    private function tillUrl(string $till, string $path): string
    {
        return ($till === self::ADMIN_TILL ? '/admin' : '/vendor') . '/pos/' . $path;
    }

    /** THE DEFECT, through the route the cashier's "new tab" button calls: the counter it opens is not one already on hold. */
    #[DataProvider('theTwoTills')]
    public function test_a_new_tab_opens_a_counter_no_held_counter_holds(string $till, int $ownProduct): void
    {
        $held = $this->everyNameTheOldCodeCouldMint();
        $this->withSession($this->aTillWhoseHoldsUseEveryName($ownProduct));

        $this->actingAtTill($till)->get($this->tillUrl($till, 'new-cart-id'))->assertRedirect();

        $opened = session(SessionKey::CURRENT_USER);
        $this->assertNotContains($opened, $held, 'the counter a new tab opens is not a counter already on hold');
        $this->assertStringStartsWith('walk-in-customer-', (string) $opened, 'and it is still a counter for a customer who gave no name');
    }

    /** And the counter it opens is empty: a new tab is a new customer, not the last one's goods. */
    #[DataProvider('theTwoTills')]
    public function test_the_counter_a_new_tab_opens_has_no_goods_on_it(string $till, int $ownProduct): void
    {
        $this->withSession($this->aTillWhoseHoldsUseEveryName($ownProduct));

        $this->actingAtTill($till)->get($this->tillUrl($till, 'new-cart-id'))->assertRedirect();

        $lines = collect(is_array(session(session(SessionKey::CURRENT_USER))) ? session(session(SessionKey::CURRENT_USER)) : [])
            ->filter(fn (mixed $line): bool => is_array($line));
        $this->assertSame([], $lines->all(), 'the new counter carries no line of anybody else\'s');
    }

    /** Every held counter still has its own line after a new tab is opened: none of them was taken over. */
    #[DataProvider('theTwoTills')]
    public function test_a_new_tab_leaves_every_held_counter_as_it_was(string $till, int $ownProduct): void
    {
        $this->withSession($this->aTillWhoseHoldsUseEveryName($ownProduct));

        $this->actingAtTill($till)->get($this->tillUrl($till, 'new-cart-id'))->assertRedirect();

        $emptied = [];
        foreach ($this->everyNameTheOldCodeCouldMint() as $name) {
            $lines = collect(is_array(session($name)) ? session($name) : [])->filter(fn (mixed $line): bool => is_array($line));
            if ($lines->count() !== 1) {
                $emptied[] = $name;
            }
        }

        $this->assertSame([], $emptied, 'no counter on hold lost or gained a line because a tab was opened');
    }

    /**
     * THE SECOND DEFECT, through the route the customer picker calls: switching the counter back to a walk-in does not write this
     * counter's lines over a held counter's.
     */
    #[DataProvider('theTwoTills')]
    public function test_switching_the_counter_to_a_walk_in_does_not_overwrite_a_held_counter(string $till, int $ownProduct): void
    {
        $session = $this->aTillWhoseHoldsUseEveryName($ownProduct);
        $session[SessionKey::CURRENT_USER] = 'saved-customer-' . self::THE_CUSTOMER;
        $session['saved-customer-' . self::THE_CUSTOMER] = [$this->aLineOf($ownProduct), $this->aLineOf($ownProduct)];
        $this->withSession($session);

        $this->actingAtTill($till)->post($this->tillUrl($till, 'change-customer'), ['user_id' => 0])->assertOk();

        $overwritten = [];
        foreach ($this->everyNameTheOldCodeCouldMint() as $name) {
            $lines = collect(is_array(session($name)) ? session($name) : [])->filter(fn (mixed $line): bool => is_array($line));
            if ($lines->count() !== 1) {
                $overwritten[] = $name . ' has ' . $lines->count();
            }
        }

        $this->assertSame([], $overwritten, 'a held counter keeps its own line when the counter on the screen becomes a walk-in');
        $this->assertNotContains(
            session(SessionKey::CURRENT_USER),
            $this->everyNameTheOldCodeCouldMint(),
            'and the walk-in counter it switched to is not one of them',
        );
    }

    /** A till with nothing on hold gets the first name, which is what the panel's own fixtures and screens have always shown. */
    public function test_the_first_walk_in_counter_of_a_session_is_the_first_name(): void
    {
        $this->assertSame('walk-in-customer-1', app(CartService::class)->aWalkInCounterNameNoHeldCounterHolds());
    }

    /** And the next one is the first name no counter answers to, whether the session holds it or merely lists it. */
    public function test_the_next_counter_skips_both_the_names_listed_and_the_names_in_use(): void
    {
        $cartService = app(CartService::class);

        session([SessionKey::CART_NAME => ['walk-in-customer-1']]);
        $this->assertSame('walk-in-customer-2', $cartService->aWalkInCounterNameNoHeldCounterHolds());

        session(['walk-in-customer-2' => [$this->aLineOf(self::IN_HOUSE)]]);
        $this->assertSame('walk-in-customer-3', $cartService->aWalkInCounterNameNoHeldCounterHolds());
    }

    /** Asking twice changes nothing: the name is an answer about the session, and `getNewCartId()` is what records it. */
    public function test_asking_for_a_name_does_not_take_it(): void
    {
        $cartService = app(CartService::class);

        $first = $cartService->aWalkInCounterNameNoHeldCounterHolds();
        $this->assertSame($first, $cartService->aWalkInCounterNameNoHeldCounterHolds());

        $cartService->getNewCartId();

        $this->assertSame($first, session(SessionKey::CURRENT_USER), 'the name it recorded is the name it answered');
        $this->assertNotSame($first, $cartService->aWalkInCounterNameNoHeldCounterHolds(), 'and the next one is a different counter');
    }

    /**
     * THE REGISTER: no file of the application names a counter by chance.
     *
     * The four sites are one call now, and a fifth written as `'walk-in-customer-' . rand(...)` or with any other roll would pass
     * every statement above while putting the odds back exactly as they were. This is what refuses it.
     */
    public function test_no_counter_name_anywhere_is_minted_by_chance(): void
    {
        $root = dirname(__DIR__, 3);
        $byChance = [];
        foreach (['app', 'Modules'] as $tree) {
            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $tree, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                foreach (file($file->getPathname()) as $number => $line) {
                    // A line of prose explaining what the defect WAS is not the defect: this file's own account of it names the old
                    // expression, and so does the one owner's docblock.
                    if (preg_match('#^\s*(?:\*|//|/\*|\#)#', $line) === 1) {
                        continue;
                    }
                    if (preg_match('/[\'"](?:walk-in-customer|saved-customer)-?[\'"]\s*\.\s*(?:rand|mt_rand|random_int|array_rand|shuffle|uniqid)\s*\(/', $line) === 1) {
                        $byChance[] = str_replace($root . '/', '', $file->getPathname()) . ':' . ($number + 1);
                    }
                }
            }
        }

        $this->assertSame([], $byChance, 'a counter name is asked of CartService::aWalkInCounterNameNoHeldCounterHolds(), never rolled');
    }
}
