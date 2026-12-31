<?php

namespace App\Http\Controllers\Vendor;

use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Models\ProductQuestion;
use App\Services\Catalogue\ProductQuestions;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What customers ask about the products of one seller. */
class ProductQuestionController extends Controller
{
    public function __construct(private readonly ProductQuestions $questions)
    {
    }

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ProductQuestion::STATUSES, true) ? $request->query('status') : null;
        $own = $this->questions->ofASeller(sellerId: (int) auth('seller')->id());

        return view('vendor-views.reviews.questions', [
            'questions' => (clone $own)->when($status, static fn ($query) => $query->where('status', $status))->with(['product', 'customer'])->latest('id')->paginate(PagedList::sizeOrTheShopsDefault())->withQueryString(),
            'counts' => $this->questions->countsOf(questions: $own),
            'status' => $status,
            'areAsked' => $this->questions->areOn(),
        ]);
    }

    public function answer(Request $request, int $id): RedirectResponse
    {
        $request->validate(['answer' => ['required', 'string', 'max:' . ProductQuestions::LONGEST_ANSWER]]);
        $sellerId = (int) auth('seller')->id();
        $this->questions->answerOfASeller(question: $this->questions->ofASeller(sellerId: $sellerId)->findOrFail($id), sellerId: $sellerId, words: $request->string('answer')->toString());
        ToastMagic::success(translate('your_answer_is_shown_once_it_was_approved'));

        return back();
    }
}
