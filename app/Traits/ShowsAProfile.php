<?php

namespace App\Traits;

use App\Http\Controllers\Web\ProfileController;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Models\RobotsMetaContent;
use App\Services\Analytics\Support\QrCode;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\AlikeProfiles;
use App\Services\Profiles\BesideAProduct;
use App\Services\Profiles\Members\MemberApproval;
use App\Services\Profiles\Members\PageAsItWouldBe;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileCard;
use App\Services\Profiles\ProfileDirectory;
use App\Services\Profiles\ProfileFollowing;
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
use Illuminate\Support\Collection;

/** What the page of somebody and the small shop of the same person ask and say alike: who is at the address, whether a draft is looked at, and what is shown of them. */
trait ShowsAProfile
{
    /**
     * @param string $address the address of the profile as it was asked for
     * @param string $further what stands behind it
     * @return array{0: PublicProfile, 1: Collection<int, ProfileCollection>|null}|RedirectResponse the profile with lists nobody else sees yet, or the way to its address
     */
    private function whoIsAt(Request $request, string $address, string $slug, bool $isPreview, string $further = ''): array|RedirectResponse
    {
        $addresses = app(ProfileAddresses::class);
        $profile = $addresses->find($slug);
        $isLookedAt = $isPreview && $profile !== null && app(ProfileSettings::class)->isPreviewing($profile);
        $asked = $isLookedAt ? PageAsItWouldBe::openedBy($request->query(ProfileController::PREVIEW)) : null;
        abort_if($profile === null || (!$isLookedAt && app(ProfileDirectory::class)->shown()->whereKey($profile->id)->doesntExist()), 404);

        $path = $addresses->path($profile);
        if ($path !== $address) {
            return redirect()->to($path . $further . ($request->getQueryString() ? '?' . $request->getQueryString() : ''), 301);
        }
        if ($asked === null) {
            return [$profile, null];
        }
        $content = app(MemberApproval::class)->contentOf($asked);

        return [app(PageAsItWouldBe::class)->of($profile, $content), app(PageAsItWouldBe::class)->listsOf($profile, $content, isForTheShop: true)];
    }

    /**
     * @param Collection<int, ProfileCollection>|null $written lists nobody else sees yet
     * @param string $opens what is sent when somebody shares it
     * @return array<string, mixed> what the page of a profile is drawn from
     */
    private function pageOf(PublicProfile $profile, ?Collection $written = null, string $opens = ProfileLink::PAGE): array
    {
        [$products, $cards, $names, $settings, $following] = [app(ProfileProducts::class), app(ProfileCard::class), app(ProfileNames::class), app(ProfileSettings::class), app(ProfileFollowing::class)];
        $lists = $products->collectionsOf($profile, $written);
        $card = $cards->of(profile: $profile, goods: $lists->flatMap->products->unique('id')->count(), followers: $following->shownOf(collect([$profile]))[$profile->id] ?? 0);
        $about = $settings->get('show.about', profile: $profile) ? $profile->said('about') : null;
        $address = url(app(ProfileAddresses::class)->path($profile));
        $shared = $settings->get('show.share', profile: $profile) ? app(ProfileLinks::class)->toShare($profile, $opens) : null;
        $listed = ['title' => $names->of($profile->type, 'list_title'), 'url' => url($profile->type->prefix)];

        return [
            'profile' => $profile,
            'card' => $card,
            'follows' => $following->isOn() ? $following->follows($profile, auth('customer')->id()) : null,
            'about' => $about,
            'look' => $cards->look(type: $profile->type, profile: $profile),
            'lists' => $lists,
            'beside' => app(BesideAProduct::class),
            'alike' => app(AlikeProfiles::class)->of($profile),
            'lookOfAlike' => $cards->look(type: $profile->type),
            'listed' => $listed,
            'addressOfThePage' => $address,
            'shared' => $shared,
            'qr' => $shared === null ? null : app(QrCode::class)->svg(text: $shared),
            'schema' => $this->schemaOf(card: $card, address: $address, listed: $listed),
            ...$this->saidOfThePage($profile, $card, $about),
        ];
    }

    /**
     * The words and the picture a page has for search engines and for whoever is sent its address: its own, or those of the page.
     *
     * @param array<string, mixed> $card
     * @return array{sharedPicture: ?string, robotsMetaContentData: RobotsMetaContent}
     */
    private function saidOfThePage(PublicProfile $profile, array $card, ?string $about): array
    {
        $hasOwn = app(ProfileSettings::class)->get('search.on');
        $picture = $hasOwn ? $profile->search_picture_full_url : null;

        return [
            'sharedPicture' => is_array($picture) && ($picture['status'] ?? 404) === 200 ? $picture['path'] : ($card['cover'] ?? $card['avatar']),
            'robotsMetaContentData' => $this->saidToSearchEngines(
                title: ($hasOwn ? $profile->said('search_title') : null) ?? $card['name'],
                description: ($hasOwn ? $profile->said('search_text') : null) ?? ($card['headline'] ?? mb_substr((string) $about, 0, 160) ?: $card['type_name']),
            ),
        ];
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
        $who = array_filter(['@type' => $card['is_person'] ? 'Person' : 'Organization', 'name' => $card['name'], 'description' => $card['headline'], 'image' => $card['avatar'], 'url' => $address, 'sameAs' => array_values($card['networks'])]);

        return $tags->renderJsonLd(['@context' => 'https://schema.org', '@type' => 'ProfilePage', 'url' => $address, 'mainEntity' => $who])
            . $tags->renderJsonLd(app(StructuredDataBuilder::class)->breadcrumbs([['name' => $listed['title'], 'url' => $listed['url']], ['name' => $card['name'], 'url' => $address]]));
    }

    /** @return bool whether a draft is looked at */
    private function open(Request $request, ProfileSystem $system): bool
    {
        $asked = $request->has(ProfileController::PREVIEW) ? PageAsItWouldBe::openedBy($request->query(ProfileController::PREVIEW)) : null;
        $draft = match (true) {
            $asked !== null => app(PageAsItWouldBe::class)->sheetOf($asked->profile, app(MemberApproval::class)->contentOf($asked)),
            $request->has(ProfileController::PREVIEW) => app(ProfileSheets::class)->openedBy($request->query(ProfileController::PREVIEW)),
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
