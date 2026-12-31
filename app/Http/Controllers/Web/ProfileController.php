<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Profile\ProfileType;
use App\Models\RobotsMetaContent;
use App\Services\Analytics\Support\QrCode;
use App\Services\Profiles\Members\MemberApproval;
use App\Services\Profiles\Members\PageAsItWouldBe;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileCard;
use App\Services\Profiles\ProfileDirectory;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileProducts;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use App\Services\Profiles\ProfileSystem;
use App\Services\Seo\SeoTagRenderer;
use App\Services\Seo\StructuredDataBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The lists of the people and shops of this shop, and the page of each. While the shop shows no profiles, none of these addresses is there.
 * What it asks is handed to each action and not kept, so that the draft one request looks at is not the answer of the next.
 */
class ProfileController extends Controller
{
    /** Asked with this, an address is read with the settings of a draft (`ProfileSheets::previewToken()`). */
    public const PREVIEW = 'profile_preview';

    public function index(Request $request, string $kind, ProfileSystem $system, ProfileDirectory $directory, ProfileCard $cards, ProfileNames $names): Response
    {
        $isPreview = $this->open(request: $request, system: $system);
        $type = ProfileType::query()->active()->where('prefix', $kind)->firstOrFail();
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';

        return $this->answer(isPreview: $isPreview, view: 'web-views.profiles.index', data: [
            'title' => $title = $names->of($type, 'list_title'),
            'text' => $text = $names->of($type, 'list_text'),
            'robotsMetaContentData' => $this->saidToSearchEngines(title: $title, description: $text),
            'cards' => $directory->page($type, $search)->withQueryString(),
            'look' => $cards->look(type: $type),
            'search' => $search,
        ]);
    }

    public function show(Request $request, string $kind, string $slug, ProfileSystem $system, ProfileAddresses $addresses, ProfileDirectory $directory, ProfileCard $cards, ProfileProducts $products, ProfileNames $names, ProfileSettings $settings): Response|RedirectResponse
    {
        $isPreview = $this->open(request: $request, system: $system);
        $profile = $addresses->find($slug);
        $isLookedAt = $isPreview && $profile !== null && $settings->isPreviewing($profile);
        $asked = $isLookedAt ? PageAsItWouldBe::openedBy($request->query(self::PREVIEW)) : null;
        abort_if($profile === null || (!$isLookedAt && $directory->shown()->whereKey($profile->id)->doesntExist()), 404);

        $path = $addresses->path($profile);
        if ($path !== "/$kind/$slug") {
            return redirect()->to($path . ($request->getQueryString() ? '?' . $request->getQueryString() : ''), 301);
        }

        $written = null;
        if ($asked !== null) {
            $content = app(MemberApproval::class)->contentOf($asked);
            [$profile, $written] = [app(PageAsItWouldBe::class)->of($profile, $content), app(PageAsItWouldBe::class)->listsOf($profile, $content, isForTheShop: true)];
        }
        $lists = $products->collectionsOf($profile, $written);
        $card = $cards->of(profile: $profile, goods: $lists->flatMap->products->unique('id')->count(), followers: $products->followersOf(collect([$profile]))[$profile->id] ?? 0);
        $about = $settings->get('show.about', profile: $profile) ? $profile->said('about') : null;
        $address = url($path);
        $listed = ['title' => $names->of($profile->type, 'list_title'), 'url' => url($profile->type->prefix)];

        return $this->answer(isPreview: $isPreview, view: 'web-views.profiles.show', data: [
            'profile' => $profile,
            'card' => $card,
            'about' => $about,
            'look' => $cards->look(type: $profile->type, profile: $profile),
            'isShared' => $settings->get('show.share', profile: $profile),
            'lists' => $lists,
            'listed' => $listed,
            'addressOfThePage' => $address,
            'qr' => app(QrCode::class)->svg(text: $address),
            'schema' => $this->schemaOf(card: $card, address: $address, listed: $listed),
            'robotsMetaContentData' => $this->saidToSearchEngines(title: $card['name'], description: $card['headline'] ?? mb_substr((string) $about, 0, 160) ?: $card['type_name']),
        ]);
    }

    private function saidToSearchEngines(string $title, string $description): RobotsMetaContent
    {
        return new RobotsMetaContent(['meta_title' => $title, 'meta_description' => $description]);
    }

    /**
     * @param array<string, mixed> $card
     * @param array{title: string, url: string} $listed
     */
    private function schemaOf(array $card, string $address, array $listed): string
    {
        $tags = app(SeoTagRenderer::class);
        $who = array_filter(['@type' => $card['is_person'] ? 'Person' : 'Organization', 'name' => $card['name'], 'description' => $card['headline'], 'image' => $card['avatar'], 'url' => $address]);

        return $tags->renderJsonLd(['@context' => 'https://schema.org', '@type' => 'ProfilePage', 'url' => $address, 'mainEntity' => $who])
            . $tags->renderJsonLd(app(StructuredDataBuilder::class)->breadcrumbs([['name' => $listed['title'], 'url' => $listed['url']], ['name' => $card['name'], 'url' => $address]]));
    }

    /** @return bool whether a draft is looked at */
    private function open(Request $request, ProfileSystem $system): bool
    {
        $asked = $request->has(self::PREVIEW) ? PageAsItWouldBe::openedBy($request->query(self::PREVIEW)) : null;
        $draft = match (true) {
            $asked !== null => app(PageAsItWouldBe::class)->sheetOf($asked->profile, app(MemberApproval::class)->contentOf($asked)),
            $request->has(self::PREVIEW) => app(ProfileSheets::class)->openedBy($request->query(self::PREVIEW)),
            default => null,
        };
        if ($draft !== null) {
            app(ProfileSettings::class)->previewing($draft);
        }
        // A look at a draft comes before the shop turns the profiles on.
        abort_unless($draft !== null || $system->isShownOn('web'), 404);

        return $draft !== null;
    }

    /** @param array<string, mixed> $data */
    private function answer(bool $isPreview, string $view, array $data): Response
    {
        $answer = response()->view($view, $data);

        return $isPreview ? $answer->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private') : $answer;
    }
}
