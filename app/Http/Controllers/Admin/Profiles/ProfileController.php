<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Profiles\ProfileRequest;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Services\Profiles\ProfileCard;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileGoods;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfilesFromShops;
use App\Services\Profiles\ProfileSystem;
use App\Services\Staff\StaffCountryScope;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The people and shops that have a public page. */
class ProfileController extends Controller
{
    private const ON_A_PAGE = 20;

    public function __construct(private readonly ProfileForm $form, private readonly StaffCountryScope $countries)
    {
    }

    public function index(Request $request, ProfileCard $cards, ProfileSystem $system, ProfilesFromShops $shops): View
    {
        $words = requestString('search');
        $like = '%' . addcslashes($words, '%_\\') . '%';
        $profiles = PublicProfile::query()->with(['type', 'shop', 'translations'])
            ->when($words !== '', static fn (Builder $query) => $query->where(static fn (Builder $either) => $either->where('name', 'like', $like)->orWhere('slug', 'like', $like)
                ->orWhereHas('shop', static fn (Builder $shop) => $shop->where('name', 'like', $like))
                ->orWhereHas('translations', static fn (Builder $said) => $said->where('key', 'name')->where('value', 'like', $like))))
            ->when((int) requestString('type'), static fn (Builder $query, int $type) => $query->ofTypes([$type]))
            ->when(in_array(requestString('status'), PublicProfile::STATUSES, true), static fn (Builder $query) => $query->where('status', requestString('status')))
            ->orderByDesc('is_featured')->orderBy('sort')->orderBy('id')->paginate(self::ON_A_PAGE)->withQueryString();

        return view('admin-views.profiles.index', [
            'profiles' => $profiles,
            'cards' => $cards->ofEach($profiles->getCollection())->keyBy('id'),
            'types' => $this->types(),
            'isOn' => $system->isShownOn('web'),
            'shopsWithout' => count($shops->plan()['to_make']),
        ]);
    }

    public function create(): View
    {
        return view('admin-views.profiles.create', [
            'types' => $this->types(),
            'languages' => ProfileForm::languages(),
            'shops' => Shop::query()->whereNotIn('id', PublicProfile::query()->whereNotNull('shop_id')->select('shop_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(ProfileRequest $request): RedirectResponse
    {
        try {
            $profile = $this->form->create(sent: $request->validated(), by: auth('admin')->id());
        } catch (ProfileRefusedException $refused) {
            return $this->refused($refused);
        }
        ToastMagic::success(translate('the_profile_is_made_and_nobody_sees_it_yet'));

        return redirect()->route('admin.profiles.edit', $profile);
    }

    public function edit(Request $request, PublicProfile $profile, ProfileCard $cards, ProfileGoods $goods): View
    {
        $page = [
            'profile' => $profile->load(['type', 'shop', 'translations', 'otherTypes', 'collections.translations', 'collections.products']),
            'card' => $cards->of(profile: $profile),
            'types' => $this->types(),
            'languages' => ProfileForm::languages(),
        ];
        // The lists above are the page's and stand whole; a new one is begun with goods of the reader's countries only.
        $this->countries->readAsTheEmployee(request: $request, admin: auth('admin')->user(), subjects: []);

        return view('admin-views.profiles.edit', $page + ['begun' => $goods->toBeginWith(requestString('add'))]);
    }

    public function update(ProfileRequest $request, PublicProfile $profile): RedirectResponse
    {
        try {
            $this->form->change(profile: $profile, sent: $request->validated());
        } catch (ProfileRefusedException $refused) {
            return $this->refused($refused);
        }
        ToastMagic::success(translate('the_profile_is_saved'));

        return back();
    }

    public function fromShops(ProfilesFromShops $shops): RedirectResponse
    {
        ToastMagic::success(translate('profiles_made') . ': ' . $shops->write(by: auth('admin')->id()));

        return back();
    }

    /** @return array<int, array{name: string, is_active: bool, prefix: string}> */
    private function types(): array
    {
        $names = app(ProfileNames::class);

        return ProfileType::query()->orderBy('sort')->orderBy('id')->get()
            ->mapWithKeys(static fn (ProfileType $type): array => [$type->id => ['name' => $names->of($type, 'one'), 'is_active' => $type->is_active, 'prefix' => $type->prefix]])->all();
    }

    private function refused(ProfileRefusedException $refused): RedirectResponse
    {
        ToastMagic::error($refused->getMessage());

        return back()->withInput();
    }
}
