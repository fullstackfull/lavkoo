{{-- Which account of the carrier the page is about. Expects $page and $accountChoices (App\Services\Fulfillment\AccountOfThePage), and $route with $parameters: the page itself. --}}
@if (count($accountChoices) > 1)
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach ($accountChoices as $choice)
            <a class="btn btn-sm {{ $choice->is($page) ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ $choice->url($route, $parameters ?? []) }}">{{ $choice->label() }}</a>
        @endforeach
    </div>
@endif
