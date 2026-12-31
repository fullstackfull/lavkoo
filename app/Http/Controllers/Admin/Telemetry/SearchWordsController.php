<?php

namespace App\Http\Controllers\Admin\Telemetry;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SearchWordsRequest;
use App\Services\Search\WordsOfTheSearch;
use Illuminate\Http\RedirectResponse;

class SearchWordsController extends Controller
{
    public function __construct(private readonly WordsOfTheSearch $words)
    {
    }

    public function update(SearchWordsRequest $request): RedirectResponse
    {
        $this->words->save(
            equalWords: (string) $request->validated('equal_words'),
            same: $request->validated('same') ?? [],
            forgivesALetter: $request->boolean('forgives_a_letter'),
        );

        return redirect()->route('admin.analytics.section', ['section' => 'search'])->with('success', translate('the_search_goes_by_these_words_now'));
    }
}
