<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Models\ProductQuestion;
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

    public function index(Request $request): JsonResponse
    {
        $own = $this->questions->ofASeller(sellerId: (int) $request->seller->id);
        $status = in_array($request->query('status'), ProductQuestion::STATUSES, true) ? $request->query('status') : null;
        $limit = max(1, min(self::MOST, $request->integer('limit', 10)));
        $page = max(1, $request->integer('offset', 1));
        $questions = (clone $own)->when($status, static fn ($query) => $query->where('status', $status))->with(['product', 'customer'])->latest('id')->paginate(perPage: $limit, page: $page);

        return response()->json([
            'is_on' => $this->questions->areOn(),
            'total_size' => $questions->total(),
            'limit' => $limit,
            'offset' => $page,
            'counts' => $this->questions->countsOf(questions: $own),
            'questions' => $questions->map($this->told(...))->values(),
        ]);
    }

    public function answer(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), ['answer' => ['required', 'string', 'max:' . ProductQuestions::LONGEST_ANSWER]]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], Response::HTTP_FORBIDDEN);
        }
        $sellerId = (int) $request->seller->id;
        $question = $this->questions->ofASeller(sellerId: $sellerId)->with(['product', 'customer'])->find($id);
        if ($question === null) {
            return response()->json(['message' => translate('not_found')], Response::HTTP_NOT_FOUND);
        }
        $this->questions->answerOfASeller(question: $question, sellerId: $sellerId, words: (string) $request->input('answer'));

        return response()->json(['message' => translate('your_answer_is_shown_once_it_was_approved'), 'question' => $this->told(question: $question)]);
    }

    /** @return array<string, mixed> */
    private function told(ProductQuestion $question): array
    {
        return [
            'id' => $question->id,
            'status' => $question->status ?? ProductQuestion::WAITING,
            'question' => $question->question,
            'asked_at' => $question->created_at?->toIso8601String(),
            'asked_by' => trim($question->customer?->f_name . ' ' . $question->customer?->l_name),
            'answer' => (string) $question->answer,
            'answered_at' => $question->answered_at?->toIso8601String(),
            'product' => ['id' => $question->product_id, 'name' => $question->product?->nameForItsReader(), 'thumbnail_full_url' => $question->product?->thumbnail_full_url],
        ];
    }
}
