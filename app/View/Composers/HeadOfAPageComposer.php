<?php

namespace App\View\Composers;

use App\Services\Seo\BeginningOfAText;
use App\Services\Seo\PagesOfTheWebsite;
use App\Services\Seo\SeoTagRenderer;
use App\Services\Seo\WrittenForAPage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\View;

/**
 * Says each thing in the head of a page once: its title, its sentence, its address, the same page in the other languages, and whether a search engine may
 * show it.
 *
 * What a page has pushed into its own head stands ("a page that wrote its own is given nothing"): two canonicals or two share titles in one head are worse
 * than none, and the head itself is asked for them, not a list of pages that would have to be kept in step.
 */
class HeadOfAPageComposer
{
    private const HEAD_STACK = 'css_or_js';

    public function __construct(
        private readonly PagesOfTheWebsite $pages,
        private readonly SeoTagRenderer    $tags,
    ) {
    }

    public function compose(View $view): void
    {
        $data = $view->getData();
        $written = ($data['robotsMetaContentData'] ?? null) instanceof Model ? $data['robotsMetaContentData'] : null;
        $given = $data['addressOfThePage'] ?? null;
        $pushed = $view->getFactory()->yieldPushContent(self::HEAD_STACK);
        $name = $this->inPlainWords($view->getFactory()->yieldContent('title'));

        $view->with([
            'titleOfThePage' => WrittenForAPage::title($written) ?: $name,
            'sentenceOfThePage' => $this->sentence(view: $view, written: $written, name: $name),
            'saidByThePage' => $this->saidIn(head: $pushed),
            'isKeptOut' => $this->pages->isKeptOutOfTheSearchEngines(request()),
            'addressesOfThePage' => str_contains($pushed, 'rel="canonical"') ? '' : $this->tags->renderCanonicalAndAlternates(
                canonicalUrl: $this->pages->canonical(request: request(), given: $given, written: $written),
                alternates: $this->pages->alternates(request: request(), given: $given, written: $written),
            ),
        ]);
    }

    /**
     * What the owner wrote for this page, else how the page itself begins. Every other page but the home is told apart from the rest by its name before the
     * words of the shop.
     */
    private function sentence(View $view, ?Model $written, string $name): string
    {
        $isAnotherPages = $this->pages->isAnotherPagesRow(request: request(), written: $written);
        $own = $isAnotherPages ? null : ($written?->meta_description ?: $written?->description);
        if (filled($own)) {
            return (string) $own;
        }

        $shop = $view->getData()['web_config'] ?? [];
        $ofTheShop = ($shop['default_meta_content'] ?? null)?->meta_description ?: ($shop['meta_description'] ?? '');
        if (request()->routeIs('home') || $name === '') {
            return BeginningOfAText::inPlainWords($ofTheShop);
        }

        $text = $this->inPlainWords($view->getFactory()->yieldContent('sentence'));

        return $text !== '' ? $text : BeginningOfAText::inPlainWords(implode(' — ', array_filter([$name, $ofTheShop])));
    }

    /** @return list<string> the names of the share tags the page wrote itself */
    private function saidIn(string $head): array
    {
        preg_match_all('/<meta\s+(?:property|name)="((?:og|twitter):[a-z_]+)"/', $head, $said);

        return array_values(array_unique($said[1]));
    }

    private function inPlainWords(string $escaped): string
    {
        return trim(html_entity_decode($escaped, ENT_QUOTES | ENT_HTML5));
    }
}
