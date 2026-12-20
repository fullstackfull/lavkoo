<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Admin\ReportController;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Throwable;

/**
 * `POST admin/report/admin-earning-duration-download-pdf` refuses a request that does not carry the figures it prints.
 *
 * **The defect**: the method began `$earning_data = $request->except('_token')` and, one line before the document was rendered, indexed
 * `$earning_data['duration']`. The route declares no validator, so a POST without that field was an `Undefined array key` -- which PHP 8 raises
 * through `HandleExceptions::handleError` as an `ErrorException`, a 500. The DOCUMENT then indexes all nine fields by name, so eight more omissions
 * were the same 500 a line later.
 *
 * The figures are still read off the POST and not worked out again, because the document is a print of the screen the operator is looking at and the
 * two must not be able to disagree. What changed is that a request which does not carry them is REFUSED.
 */
class TheEarningDocumentRefusesAPostThatDoesNotCarryItsFiguresTest extends TestCase
{
    /** Every field the document indexes, read out of the Blade file itself rather than typed here a second time. */
    private const DOCUMENT = 'resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php';

    public function test_a_post_that_names_no_duration_is_refused_and_is_not_an_undefined_key(): void
    {
        $raised = $this->whatItRaises(new Request($this->figures()));

        $this->assertInstanceOf(ValidationException::class, $raised, 'a request with no duration must be refused, not answered with a 500');
        $this->assertArrayHasKey('duration', $raised->errors());
    }

    public function test_each_of_the_eight_figures_is_required_one_at_a_time(): void
    {
        foreach (ReportController::EARNING_DOCUMENT_FIGURES as $figure) {
            $without = $this->figures() + ['duration' => 'this_year'];
            unset($without[$figure]);

            $raised = $this->whatItRaises(new Request($without));

            $this->assertInstanceOf(ValidationException::class, $raised, $figure . ' is indexed by the document and must be required');
            $this->assertArrayHasKey($figure, $raised->errors(), $figure);
        }
    }

    /** A word in a money column of a printed document is refused too, which is the same rule the panel's other figures follow. */
    public function test_a_word_where_a_figure_belongs_is_refused(): void
    {
        foreach (ReportController::EARNING_DOCUMENT_FIGURES as $figure) {
            // array_merge and not `+`: on a key both sides hold, `+` keeps the LEFT value, so the word would have been discarded and
            // this case would have passed while proving nothing.
            $raised = $this->whatItRaises(new Request(
                array_merge(['duration' => 'this_year'], $this->figures(), [$figure => 'nine hundred']),
            ));

            $this->assertInstanceOf(ValidationException::class, $raised, $figure . ' must be a number');
            $this->assertArrayHasKey($figure, $raised->errors(), $figure);
        }
    }

    /**
     * ANTI-VACUITY: the controller requires exactly the fields the document indexes, counted off the Blade file.
     *
     * Without this, a tenth field added to the document would be a 500 again and every case above would still pass.
     */
    public function test_the_fields_required_are_the_fields_the_document_prints(): void
    {
        $document = (string) file_get_contents(base_path(self::DOCUMENT));

        $this->assertSame(
            1,
            preg_match_all("/earning_data\['duration'\]/", $document) > 0 ? 1 : 0,
            'the document prints the window it was asked for',
        );

        preg_match_all("/earning_data\['([a-z_]+)'\]/", $document, $found);
        $printed = array_values(array_unique($found[1]));
        sort($printed);

        $required = ReportController::EARNING_DOCUMENT_FIGURES;
        $required[] = 'duration';
        sort($required);

        $this->assertSame($printed, $required, 'the route must require exactly what the document indexes, or an omission is a 500 again');
    }

    /** A request carrying all nine gets past the refusal: it reaches the document, which is what the next line asks the world for. */
    public function test_a_request_that_carries_all_nine_is_not_refused(): void
    {
        $raised = $this->whatItRaises(new Request(['duration' => 'this_year'] + $this->figures()));

        $this->assertNotInstanceOf(
            ValidationException::class,
            $raised,
            'a complete request must not be refused: whatever it raises after that is the document asking for a world this case does not build',
        );
    }

    /** @return array<string, string> the eight figures, as the screen's hidden fields post them */
    private function figures(): array
    {
        return array_fill_keys(ReportController::EARNING_DOCUMENT_FIGURES, '0');
    }

    private function whatItRaises(Request $request): ?Throwable
    {
        try {
            app(ReportController::class)->admin_earning_duration_download_pdf($request);
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }
}
