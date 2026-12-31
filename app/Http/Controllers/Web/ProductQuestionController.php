<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Catalogue\ProductQuestions;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProductQuestionController extends Controller
{
    public function __construct(private readonly ProductQuestions $questions)
    {
    }

    public function ask(Request $request, int $productId): RedirectResponse
    {
        abort_unless($this->questions->areOn(), Response::HTTP_NOT_FOUND);
        $product = Product::inCurrentStorefront()->active()->findOrFail($productId);
        $request->validate(['question' => ['required', 'string', 'min:3', 'max:' . ProductQuestions::LONGEST_QUESTION]]);
        $this->questions->ask(product: $product, customer: auth('customer')->user(), words: $request->string('question')->toString());
        Toastr::success(translate('your_question_was_sent_and_the_answer_comes_to_your_inbox'));

        return redirect()->to(route('product', $product->slug) . '#questions');
    }
}
