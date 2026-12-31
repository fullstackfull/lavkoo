<?php

namespace Tests\Feature\Profiles;

use App\Models\Product;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Services\Catalog\FilmOfAProduct;
use App\Services\Profiles\BesideAProduct;
use App\Services\Profiles\Members\MemberApproval;
use App\Services\Profiles\Members\PageAsItWouldBe;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileGoods;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\WholeShop;

/** A picture or a film beside a product of somebody's list: by a file or by an address, never before the shop said yes, and no file is left behind. */
class AFilmStandsBesideAProductTest extends ProfilesOfTheWholeShopTestCase
{
    use LetsAMemberIn;

    private const FILM = 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ';

    private PublicProfile $page;

    private Product $product;

    private ProfileCollection $list;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->page = $this->published('influencer', ['slug' => 'noor', 'name' => 'Noor', 'on_app' => true]);
        $this->product = Product::query()->findOrFail(WholeShop::PRODUCT);
        $this->list = app(ProfileGoods::class)->write($this->page, ['kind' => 'picks', 'is_shown' => true, 'products' => [['id' => $this->product->id, 'says' => 'Mine']]]);
    }

    /** @return array<string, array{string, ?string}> */
    public static function copied(): array
    {
        return [
            'the page of a film' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=12s', self::FILM],
            'a film of a list' => ['https://m.youtube.com/watch?list=PL1&v=dQw4w9WgXcQ', self::FILM],
            'the short address' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', self::FILM],
            'a short film' => ['youtube.com/shorts/dQw4w9WgXcQ', self::FILM],
            'another site' => ['https://evil.example/watch?v=dQw4w9WgXcQ', null],
            'a host that only ends alike' => ['https://notyoutube.com/watch?v=dQw4w9WgXcQ', null],
            'a script' => ['javascript:alert(1)//youtu.be/dQw4w9WgXcQ', null],
            'no film' => ['https://www.youtube.com/@noor', null],
        ];
    }

    #[DataProvider('copied')]
    public function test_only_a_film_of_youtube_is_kept(string $copied, ?string $kept): void
    {
        $this->assertSame($kept, FilmOfAProduct::embedOf($copied));
        $kept === null || $this->assertSame($kept, FilmOfAProduct::addressOf($kept));
    }

    public function test_as_shipped_nothing_is_taken_and_nothing_is_shown(): void
    {
        $this->turnOn(['system.app' => true, 'door.on' => true]);
        $member = $this->letIn($this->page);
        $this->asTheMember($member)->get(route('member.goods'))->assertOk()->assertDontSee('[beside]', false);
        $this->save($member, ['beside_link' => 'https://youtu.be/dQw4w9WgXcQ']);
        $this->assertNull(ProfileChangeRequest::query()->sole()->content['goods'][0]['products'][0]['media']);

        $this->list->products()->updateExistingPivot($this->product->id, ['media_kind' => BesideAProduct::LINK, 'media' => self::FILM]);
        $this->asACustomer()->get(app(ProfileAddresses::class)->path($this->page))->assertOk()->assertDontSee('lk-person__beside', false);
        $this->getJson('/api/v1/profiles/noor')->assertOk()->assertJsonMissingPath('lists.0.products.0.beside');
    }

    public function test_what_a_member_puts_there_is_seen_after_the_yes_of_the_shop(): void
    {
        $this->turnOn(['system.app' => true, 'door.on' => true, 'beside.on' => true]);
        $member = $this->letIn($this->page);
        $address = app(ProfileAddresses::class)->path($this->page);
        $this->save($member, ['beside' => UploadedFile::fake()->image('me.jpg', 600, 750)]);
        $picture = ProfileChangeRequest::query()->sole()->content['goods'][0]['products'][0]['media'];
        Storage::disk('public')->assertExists(ProfileForm::FOLDER . $picture);
        $this->asACustomer()->get($address)->assertDontSee($picture);

        $this->asTheMember($member)->get(route('member.goods'))->assertOk()->assertSee($picture);
        $this->post(route('member.send'));
        $this->approve();
        $this->asACustomer()->get($address)->assertOk()->assertSee($picture)->assertSee('loading="lazy"', false);
        $this->getJson('/api/v1/profiles/noor')->assertJsonPath('lists.0.products.0.beside.kind', 'picture');

        // A list saved by an app that knows nothing of it keeps it.
        $this->asTheApp($member, 'POST', "goods/{$this->list->id}", ['kind' => 'picks', 'is_shown' => 1, 'products' => [['id' => $this->product->id, 'says' => 'Still mine']]])->assertOk()
            ->assertJsonPath('lists.0.products.0.beside.kind', 'picture')->assertJsonPath('beside.may_be', BesideAProduct::KINDS);

        // A film in its place: the picture stays while customers see it, and is deleted when the page names the film.
        $this->asTheApp($member, 'POST', "goods/{$this->list->id}", ['kind' => 'picks', 'is_shown' => 1, 'products' => [['id' => $this->product->id, 'beside_link' => 'https://youtu.be/dQw4w9WgXcQ']]])->assertOk();
        Storage::disk('public')->assertExists(ProfileForm::FOLDER . $picture);
        $this->asTheApp($member, 'POST', 'page/send')->assertOk();
        $this->approve();
        Storage::disk('public')->assertMissing(ProfileForm::FOLDER . $picture);
        $this->asACustomer()->get($address)->assertSee(self::FILM);
    }

    public function test_a_draft_that_is_thrown_away_leaves_no_file_and_the_page_as_it_was(): void
    {
        $this->turnOn(['door.on' => true, 'beside.on' => true]);
        $member = $this->letIn($this->page);
        $this->save($member, ['beside' => UploadedFile::fake()->image('me.jpg', 600, 750)]);
        $this->assertCount(1, Storage::disk('public')->files(ProfileForm::FOLDER));
        $this->post(route('member.throw-away'));
        $this->assertSame([], Storage::disk('public')->files(ProfileForm::FOLDER));
        $this->assertNull($this->list->products()->first()->pivot->media);
    }

    public function test_the_shop_takes_only_what_it_chose_and_no_other_kind_of_file(): void
    {
        $this->turnOn(['door.on' => true, 'beside.on' => true, 'beside.what' => ['picture']]);
        $member = $this->letIn($this->page);
        $this->save($member, ['beside_link' => 'https://youtu.be/dQw4w9WgXcQ']);
        $this->assertNull(ProfileChangeRequest::query()->sole()->content['goods'][0]['products'][0]['media']);

        foreach ([UploadedFile::fake()->createWithContent('me.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), UploadedFile::fake()->createWithContent('me.php', '<?php'), UploadedFile::fake()->create('me.jpg', getFileUploadMaxSize(unit: 'kb') + 1, 'image/jpeg')] as $file) {
            $this->save($member, ['beside' => $file])->assertSessionHasErrors('products.0.beside');
        }
        $this->save($member, ['beside_link' => 'https://evil.example/a'])->assertSessionHasErrors('products.0.beside_link');
    }

    public function test_the_panel_takes_it_away_again(): void
    {
        $this->turnOn(['beside.on' => true]);
        $goods = app(ProfileGoods::class);
        $line = ['kind' => 'picks', 'is_shown' => true];
        $goods->write($this->page, $line + ['products' => [['id' => $this->product->id, 'beside' => UploadedFile::fake()->image('me.png')]]], $this->list);
        $this->assertSame('picture', $this->list->products()->first()->pivot->media_kind);
        $goods->write($this->page, $line + ['products' => [['id' => $this->product->id, 'without_beside' => '1']]], $this->list);
        $this->assertNull($this->list->products()->first()->pivot->media);
        $this->assertSame([], Storage::disk('public')->files(ProfileForm::FOLDER));
    }

    /** @param array<string, mixed> $line */
    private function save(ProfileMember $member, array $line): TestResponse
    {
        return $this->asTheMember($member)->post(route('member.goods.save', $this->list->id), ['kind' => 'picks', 'is_shown' => 1, 'products' => [['id' => $this->product->id, 'says' => 'Mine'] + $line]]);
    }

    private function approve(): void
    {
        $request = ProfileChangeRequest::query()->waiting()->sole();
        app(MemberApproval::class)->approve($request, app(PageAsItWouldBe::class)->mark($request));
    }
}
