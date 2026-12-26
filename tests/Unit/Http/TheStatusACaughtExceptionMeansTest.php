<?php

namespace Tests\Unit\Http;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Modules\AI\app\Exceptions\ApiException;
use Modules\AI\app\Exceptions\UsageLimitException;
use Modules\AI\app\Traits\AnswersACaughtException;
use PDOException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * `AnswersACaughtException` is the one reader of "what HTTP status does this caught exception mean".
 *
 * Before it, forty-eight catch blocks in this module each worked that out with
 * `$e->getCode() > 0 ? $e->getCode() : 500`. A `QueryException` carries a STRING SQLSTATE as its code,
 * and a string like '42S02' satisfies `> 0` under PHP's loose comparison while failing `is_int()`, so
 * the ternary handed a string to `Controller::errorResponse(string $message, int $status)` and the catch
 * block raised a `TypeError` of its own. The first test below is that comparison, written out, so the
 * reason this reader exists cannot be lost.
 */
class TheStatusACaughtExceptionMeansTest extends TestCase
{
    private object $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->controller = new class extends Controller {
            use AnswersACaughtException;

            public function statusOf(\Throwable $exception): int
            {
                return $this->statusTheExceptionMeans(exception: $exception);
            }

            public function responseFor(\Throwable $exception): JsonResponse
            {
                return $this->errorResponseFor($exception);
            }
        };

        // The language the refusal is written in is a setting of the shop.
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('business_settings');
        parent::tearDown();
    }

    public function test_a_database_errors_code_is_a_string_that_the_old_ternary_called_a_status(): void
    {
        $exception = $this->aMissingTableError();

        $this->assertIsString($exception->getCode(), 'a QueryException carries its SQLSTATE, not a number');
        $this->assertTrue($exception->getCode() > 0, 'which is why the old ternary passed it through');
        $this->assertFalse(is_int($exception->getCode()), 'and why errorResponse(int $status) refused it');
    }

    public function test_a_database_error_means_a_server_error(): void
    {
        $this->assertSame(500, $this->controller->statusOf($this->aMissingTableError()));
    }

    public function test_a_real_database_error_from_this_connection_means_a_server_error(): void
    {
        try {
            DB::select('select * from a_table_this_installation_does_not_have');
            $this->fail('the read was expected to fail');
        } catch (QueryException $exception) {
            $this->assertIsString($exception->getCode());
            $this->assertSame(500, $this->controller->statusOf($exception));
        }
    }

    public function test_an_exception_that_names_a_status_keeps_it(): void
    {
        $this->assertSame(404, $this->controller->statusOf(new Exception('not installed', 404)));
        $this->assertSame(403, $this->controller->statusOf(new Exception('not yours', 403)));
    }

    public function test_an_exception_that_names_no_status_means_a_server_error(): void
    {
        $this->assertSame(500, $this->controller->statusOf(new Exception('something went wrong')));
        $this->assertSame(500, $this->controller->statusOf(new Exception('something went wrong', 0)));
    }

    public function test_a_code_outside_the_range_a_response_can_carry_means_a_server_error(): void
    {
        $this->assertSame(500, $this->controller->statusOf(new Exception('a provider code', 1009)));
        $this->assertSame(500, $this->controller->statusOf(new Exception('a provider code', 42)));
        $this->assertSame(500, $this->controller->statusOf(new Exception('a negative code', -1)));
    }

    public function test_the_modules_own_exception_is_asked_for_its_declared_status(): void
    {
        $this->assertSame(403, $this->controller->statusOf(new ApiException('no key configured')));
        $this->assertSame(429, $this->controller->statusOf(new UsageLimitException('out of generations', 429)));
    }

    public function test_the_modules_own_exception_carries_that_status_as_its_code_too(): void
    {
        $exception = new ApiException('out of generations', 429);

        $this->assertSame($exception->getStatusCode(), $exception->getCode(), 'the nine catch arms that asked getStatusCode() were answering the same question as the rest');
    }

    public function test_the_modules_own_exception_with_an_impossible_status_means_a_server_error(): void
    {
        $this->assertSame(500, $this->controller->statusOf(new ApiException('nothing happened', 0)));
    }

    public function test_a_refusal_the_module_wrote_carries_its_own_message_and_status(): void
    {
        $response = $this->controller->responseFor(new ApiException('The auction add-on is not installed', 404));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(
            ['success' => false, 'message' => 'The auction add-on is not installed', 'data' => []],
            $response->getData(true),
        );
    }

    public function test_the_refusal_for_a_database_error_is_a_json_refusal_and_not_a_type_error(): void
    {
        $response = $this->controller->responseFor($this->aMissingTableError());

        $this->assertSame(500, $response->getStatusCode());
        $this->assertFalse($response->getData(true)['success']);
    }

    /** It carried the text of whatever failed, which is for the log and not for whoever asked. The status it means is unchanged. */
    public function test_what_the_module_did_not_write_is_reported_and_not_told(): void
    {
        Exceptions::fake();

        foreach ([$this->aMissingTableError(), new Exception('a key was refused by the host 10.0.0.1', 401)] as $failure) {
            $response = $this->controller->responseFor($failure);

            $this->assertSame(['success' => false, 'message' => translate('something_went_wrong'), 'data' => []], $response->getData(true));
            $this->assertSame($this->controller->statusOf($failure), $response->getStatusCode());
        }

        Exceptions::assertReportedCount(2);
    }

    private function aMissingTableError(): QueryException
    {
        $driver = new class ('SQLSTATE[42S02]: Base table or view not found: 1146') extends PDOException {
            public function __construct(string $message)
            {
                parent::__construct($message);
                $this->code = '42S02';
            }
        };

        return new QueryException('mysql', 'select * from `categories`', [], $driver);
    }
}
