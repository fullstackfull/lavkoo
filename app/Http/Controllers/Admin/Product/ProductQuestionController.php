<?php

namespace App\Http\Controllers\Admin\Product;

use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\ProductQuestion;
use App\Services\Catalogue\ProductQuestions;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What customers ask about the products, and what of the answers the shop shows. */
class ProductQuestionController extends Controller
{
    public function __construct(private readonly ProductQuestions $questions)
    {
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ProductQuestion::STATUSES, true) ? $request->query('status') : null;

        return view('admin-views.reviews.questions', [
            'questions' => ProductQuestion::query()->when($status, static fn ($query) => $query->where('status', $status))->with(['product.seller.shop', 'customer'])->latest('id')->paginate(PagedList::sizeOrTheShopsDefault())->withQueryString(),
            'counts' => $this->questions->countsOf(questions: ProductQuestion::query()),
            'status' => $status,
            'areAsked' => $this->questions->areOn(),
        ]);
    }

    public function show(Request $request, ProductQuestion $question): RedirectResponse
    {
        $request->validate(['answer' => ['required', 'string', 'max:' . ProductQuestions::LONGEST_ANSWER]]);
        $this->questions->show(question: $question, adminId: (int) auth('admin')->id(), words: $request->string('answer')->toString());
        ToastMagic::success(translate('everybody_can_read_the_answer_now'));

        return back();
    }

    public function hide(ProductQuestion $question): RedirectResponse
    {
        $this->questions->hide(question: $question);
        ToastMagic::success(translate('hidden_from_the_shop'));

        return back();
    }
}
