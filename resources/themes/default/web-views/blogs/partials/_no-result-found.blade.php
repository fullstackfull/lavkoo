<x-lk.empty scene="search_none" :title="translate('no_article_has_these_words')" :text="translate('Try_a_different_approach_or_keyword.')">
    <x-lk.button kind="quiet" :href="route($blogListRoute, $blogKeeps)">{{ translate('all_articles') }}</x-lk.button>
</x-lk.empty>
