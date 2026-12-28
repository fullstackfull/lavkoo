{{-- Which account of the carrier the page is about. Expects $page and $accountChoices (App\Services\Fulfillment\AccountOfThePage), and $route with $parameters: the page itself. --}}
@if (count($accountChoices) > 1)
    <x-k.way class="k-lane" :label="translate('whose_account')">
        @foreach ($accountChoices as $choice)
            <x-k.way-to :href="$choice->url($route, $parameters ?? [])" :open="$choice->is($page)">@if ($choice->isPlatformWide())<x-k.icon name="globe" :size="16" />@else<x-k.flag :market="$choice->country" />@endif{{ $choice->label() }}</x-k.way-to>
        @endforeach
    </x-k.way>
@endif
