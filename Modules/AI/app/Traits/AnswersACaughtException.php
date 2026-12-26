<?php

namespace Modules\AI\app\Traits;

use Illuminate\Http\JsonResponse;
use Modules\AI\app\Exceptions\ApiException;
use Throwable;

/**
 * One answer to "what HTTP status does this caught exception mean", for the controllers of this module.
 *
 * Every handler here is a `try` around one AI call with a `catch` that turns the exception into
 * `Controller::errorResponse()`, which declares `int $status`. Forty-eight of those catch blocks each
 * worked the status out for themselves with `$e->getCode() > 0 ? $e->getCode() : 500`, and that ternary
 * is wrong for exactly the exception class a database-backed helper is most likely to throw: a
 * `QueryException` carries a STRING SQLSTATE as its code ('42S02' for a missing table), which is truthy
 * and `> 0` under PHP's loose comparison, so the string went through and `errorResponse()` raised a
 * `TypeError` inside the catch block itself. The request then died 500 with a framework message in place
 * of the JSON refusal the block was written to return. Measured live on 2026-12-18 at
 * `API/V3/AIAuctionProductController::setupAutoFill()`, whose template reads the tax tables.
 *
 * The reader below asks the one question once. `ApiException` already declares `int $status` and answers
 * `getStatusCode()`; anything else is trusted only when its code is an integer inside the range HTTP
 * statuses occupy, because `response()->json()` refuses the rest. Everything else means 500.
 *
 * The words follow the same line: an `ApiException` was written by this module for whoever asked, and is told. Anything
 * else is the text of a database, a provider or PHP: it is reported, and the caller is told that something went wrong.
 *
 * For use in a subclass of `App\Http\Controllers\Controller`, whose `errorResponse()` this wraps.
 */
trait AnswersACaughtException
{
    private const SERVER_ERROR = 500;

    private const LOWEST_HTTP_STATUS = 100;

    private const HIGHEST_HTTP_STATUS = 599;

    protected function errorResponseFor(Throwable $exception): JsonResponse
    {
        if (!$exception instanceof ApiException) {
            report($exception);
        }

        return $this->errorResponse(
            message: $exception instanceof ApiException ? $exception->getMessage() : translate('something_went_wrong'),
            status: $this->statusTheExceptionMeans(exception: $exception),
        );
    }

    protected function statusTheExceptionMeans(Throwable $exception): int
    {
        $status = $exception instanceof ApiException ? $exception->getStatusCode() : $exception->getCode();

        return is_int($status) && $status >= self::LOWEST_HTTP_STATUS && $status <= self::HIGHEST_HTTP_STATUS
            ? $status
            : self::SERVER_ERROR;
    }
}
