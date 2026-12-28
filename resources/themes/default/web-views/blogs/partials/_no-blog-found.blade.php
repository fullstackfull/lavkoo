<x-lk.empty scene="bottle_empty" :title="translate('nothing_is_written_here_yet')" :text="translate('the_next_article_will_stand_in_this_place')">
    <x-lk.button kind="quiet" :href="route($blogListRoute, $blogKeeps)">{{ translate('all_articles') }}</x-lk.button>
</x-lk.empty>
