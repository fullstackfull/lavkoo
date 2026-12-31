<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Catalogue\ProductQuestions;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class ProductQuestionController extends Controller
{
    private const MOST = 50;

    public function __construct(private readonly ProductQuestions $questions)
    {
    }

    public function index(Request $request, int $productId): JsonResponse
    {
        if ($this->sold(productId: $productId) === null) {
            return $this->thereIsNone();
        }
        $limit = max(1, min(self::MOST, $request->integer('limit', 10)));
        $shown = $this->questions->shownOf(productId: $productId, many: $limit, page: max(1, $request->integer('offset', 1)));

        return response()->json([
            'total_size' => $shown->total(),
            'limit' => $limit,
            'offset' => $shown->currentPage(),
            'beware' => translate('the_answers_are_general_and_take_the_place_of_no_doctor_or_pharmacist'),
            'questions' => array_map($this->questions->told(...), $shown->items()),
        ]);
    }

    public function ask(Request $request, int $productId): JsonResponse
    {
        $validator = Validator::make($request->all(), ['question' => ['required', 'string', 'min:3', 'max:' . ProductQuestions::LONGEST_QUESTION]]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], Response::HTTP_FORBIDDEN);
        }
        $product = $this->sold(productId: $productId);
        if ($product === null) {
            return $this->thereIsNone();
        }
        $this->questions->ask(product: $product, customer: $request->user(), words: (string) $request->input('question'));

        return response()->json(['message' => translate('your_question_was_sent_and_the_answer_comes_to_your_inbox')]);
    }

    private function sold(int $productId): ?Product
    {
        return $this->questions->areOn() ? Product::inCurrentStorefront()->active()->find($productId) : null;
    }

    private function thereIsNone(): JsonResponse
    {
        return response()->json(['message' => translate('product_not_found')], Response::HTTP_NOT_FOUND);
    }
}
