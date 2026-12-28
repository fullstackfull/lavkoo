{{-- Which way a column is ordered, beside its name. Expects $isSorted and $isAscending (bool). --}}
@if ($isSorted)<span class="k-cost-sorted" role="img" aria-label="{{ $isAscending ? translate('ascending') : translate('descending') }}"><x-k.icon :name="$isAscending ? 'chevron-up' : 'chevron-down'" :size="13" /></span>@endif
