<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Admin\OperationalCosts\CsvDownload;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\OdooTaxRegistration;
use App\Services\Odoo\Taxes\TaxCompanies;
use App\Services\Odoo\Taxes\TaxFile;
use App\Services\Odoo\Taxes\TaxReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What the taxes of a company come to in a period, for its accountant. It is no return and files nothing. */
class OdooTaxReportController extends Controller
{
    private const COLUMNS = ['registration', 'country', 'currency', 'direction', 'tax_kind', 'treatment', 'rule', 'rate', 'lines', 'net', 'tax', 'deductible', 'not_deductible', 'corrected_net', 'corrected_tax'];

    public function __construct(private readonly TaxCompanies $companies, private readonly TaxReport $report)
    {
    }

    public function index(Request $request): View
    {
        $entity = TaxFile::isReady() ? $this->companies->toShow($request->input(TaxCompanies::COMPANY)) : null;
        if ($entity === null) {
            return view('admin-views.accounting.odoo.taxes.nothing-yet', ['isReady' => TaxFile::isReady()]);
        }
        [$from, $until] = $this->period($request, $entity);

        $report = $this->report->of(legalEntityId: $entity->id, from: $from, until: $until);

        return view('admin-views.accounting.odoo.taxes.report', [
            'companies' => $this->companies->all(),
            'entity' => $entity,
            'from' => $from,
            'until' => $until,
            'report' => $report,
            'scales' => OdooTaxFigures::scales($report['rows']),
            'registrations' => OdooTaxRegistration::query()->where('legal_entity_id', $entity->id)->get()->keyBy('id'),
        ]);
    }

    public function download(Request $request, CsvDownload $download): StreamedResponse
    {
        $entity = $this->companies->toChange($request->input(TaxCompanies::COMPANY));
        [$from, $until] = $this->period($request, $entity);
        $report = $this->report->of(legalEntityId: $entity->id, from: $from, until: $until);
        $rows = array_map(static fn (array $row): array => array_map(static fn (string $column): mixed => $row[$column], self::COLUMNS), $report['rows']);
        // What is not decided goes into the file too, without a figure: a file that left it out would read as complete.
        foreach ($report['open'] as $open) {
            $rows[] = ['', $entity->country, $open['currency'], '', '', 'not_decided', $open['missing'], '', $open['lines'], '', '', '', '', '', ''];
        }

        return $download->stream(filename: "taxes-{$entity->id}-{$from}-{$until}.csv", headings: self::COLUMNS, rows: $rows);
    }

    /** @return array{0: string, 1: string} the month before this one, in the time of the company's country, when none is asked for */
    private function period(Request $request, LegalEntity $entity): array
    {
        $said = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $last = Carbon::now(config("gcc.storefronts.countries.{$entity->country}.timezone") ?: config('app.timezone'))->startOfMonth()->subMonth();

        return [$said['from'] ?? $last->toDateString(), $said['until'] ?? $last->copy()->endOfMonth()->toDateString()];
    }
}
