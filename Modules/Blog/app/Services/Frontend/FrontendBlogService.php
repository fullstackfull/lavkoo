<?php

namespace Modules\Blog\app\Services\Frontend;

use App\Services\Seo\StorefrontSeo;
use App\Services\Theme\LocalisedSettings;
use DOMDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Modules\Blog\app\Models\Blog;
use Modules\Blog\app\Models\BlogCategory;
use Modules\Blog\app\Models\BlogTranslation;

class FrontendBlogService
{
    public function getCheckLocale(object|array $request): void
    {
        if ($request->has('locale') && !empty($request['locale'])) {
            foreach (webConfigList(name: 'language') as $language) {
                if ($request['locale'] == getLanguageCode($language['code'])) {
                    session()->put('local', $language['code']);
                    App::setLocale(getLanguageCode(country_code: $language['code']));
                    // The direction goes with the language, not only where the entry names one: `getDefaultLanguage()` fills both
                    // ONLY on the branch where the session holds no language, so once this has set `local` it never looks at the
                    // direction again. Left behind, the previous language's direction stays for the rest of the visit, and a fresh
                    // session keeps none at all. `?? 'ltr'` is the fallback POST /change-language has always applied.
                    session()->put('direction', $language['direction'] ?? 'ltr');
                }
            }
        }
    }

    /**
     * The same post in each language it was written in and the shop shows, for a search engine. The row itself holds the English text, and a draft is nobody's
     * page yet.
     *
     * @return array<string, string> the language as a browser knows it => address
     */
    public static function alternatesOf(Blog $post): array
    {
        $written = $post->translations->where('is_draft', 0)->where('value', '!=', '')->pluck('locale')->push('en')->all();

        return app(StorefrontSeo::class)->alternatesInTheMarketInForce(
            url: route('frontend.blog.details', ['slug' => $post->slug]),
            languageCodes: array_values(array_intersect(LocalisedSettings::activeLocales(), $written)),
        );
    }

    function getModifiedDescription(string|null $description): bool|string
    {
        if ($description) {
            $domDocument = new DOMDocument('1.0', 'UTF-8');
            libxml_use_internal_errors(true);
            $domDocument->loadHTML(mb_convert_encoding($description, 'HTML-ENTITIES', 'UTF-8'));
            libxml_clear_errors();

            foreach ($domDocument->getElementsByTagName('h2') as $index => $blogTag) {
                $blogTag->setAttribute('id', 'article-section-' . $index);
            }
            return $domDocument->saveHTML();
        }
        return $description;
    }

    function getModifiedDescriptionLinks($description): array
    {
        $blogLinks = [];
        if ($description) {
            $domDocument = new DOMDocument('1.0', 'UTF-8');
            libxml_use_internal_errors(true);
            $domDocument->loadHTML(mb_convert_encoding($description, 'HTML-ENTITIES', 'UTF-8'));
            libxml_clear_errors();

            foreach ($domDocument->getElementsByTagName('h2') as $index => $blogTag) {
                $blogLinks[] = [
                    'id' => 'article-section-' . $index,
                    'text' => $blogTag->textContent
                ];
            }
        }
        return $blogLinks;
    }

    /**
     * Which of the blog's two surfaces is being served, and the four route names that surface links with.
     *
     * The answer is the ROUTE that matched, not the address. It was `strpos(url()->current(), '/app')` at twelve
     * sites -- these four lines, copied three times -- and `strpos` asks whether '/app' appears ANYWHERE in the
     * address. `/blog/apple-watch-review` contains it, inside the slug, so the website's reader was handed the
     * application's shell: no site header, no footer, the "download our app" card suppressed, and every link in
     * the page pointing at `app.blog.*`. Slugs are made from titles, so "Apple" is an ordinary word for a shop's
     * blog rather than a contrived one, and an install served from any path holding "app" did the same to every
     * post it has.
     *
     * The three addresses under `/app` are named `app.blog.*` and nothing else is, so the route name is the only
     * thing that actually distinguishes the two surfaces. The admin's draft preview renders the details view
     * through `admin.blog.draft-preview` and so gets the website's surface, which is the answer it got before.
     *
     * @return array<string, string|array<string, string>>
     */
    public function platformViewData(): array
    {
        $isApplicationSurface = request()->routeIs('app.blog.*');

        return [
            'blogPlatform' => $isApplicationSurface ? 'app' : 'web',
            'blogListRoute' => $isApplicationSurface ? 'app.blog.index' : 'frontend.blog.index',
            'popularBlogListRoute' => $isApplicationSurface ? 'app.blog.popular-blog' : 'frontend.blog.popular-blog',
            'blogDetailsRoute' => $isApplicationSurface ? 'app.blog.details' : 'frontend.blog.details',
            // The app opens the pages in its own language and light, and every link of theirs takes both along.
            'blogKeeps' => $isApplicationSurface ? array_filter(request()->only(['locale', 'theme'])) : [],
        ];
    }

    public static function plainText(?string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)), ENT_QUOTES)));
    }

    /** At a calm pace of 180 words a minute, and never less than one. */
    public static function minutesToRead(?string $html): int
    {
        return max(1, (int) ceil(count(explode(' ', self::plainText(html: $html))) / 180));
    }

    /** The details page of one post as it is live. The public and the admin preview both render through here. */
    public function detailsView(Blog $blogData): View
    {
        $popularBlogList = Blog::active()->where('is_published', 1)->where('id', '!=', $blogData['id'])->with(['category' => function ($query) {
            return $query->active();
        }, 'translations'])->latest()->paginate(3);
        $articleLinks = $this->getModifiedDescriptionLinks(description: $blogData['description']);
        $updatedDescription = $this->getModifiedDescription(description: $blogData['description']);

        return view(VIEW_FILE_NAMES['frontend_blog_details_view'], [
            'blogData' => $blogData,
            'popularBlogList' => $popularBlogList,
            'articleLinks' => $articleLinks,
            'updatedDescription' => $updatedDescription,
            ...$this->platformViewData(),
        ]);
    }

    /** The post as its unpublished draft reads. Used only for an admin's preview; nothing is saved. */
    public function withDraftApplied(Blog $blogData): Blog
    {
        $draftData = $blogData->draft();
        if (empty($draftData)) {
            return $blogData;
        }

        $translatedData = BlogTranslation::where(['translation_id' => $blogData['id'], 'locale' => getDefaultLanguage(), 'is_draft' => 1])->get();
        $blogData->title = $translatedData?->firstWhere('key', 'title')?->value ?? $draftData['title'] ?? '';
        $blogData->description = $translatedData?->firstWhere('key', 'description')?->value ?? $draftData['description'] ?? '';
        $blogData->category = BlogCategory::where('id', ($draftData['category_id'] ?? 0))->first();
        $blogData->writer = $draftData['writer'] ?? '';
        $blogData->publish_date = $draftData['publish_date'] ?? '';
        $blogData->image = $blogData?->draft_image ?? null;

        return $blogData;
    }
}
