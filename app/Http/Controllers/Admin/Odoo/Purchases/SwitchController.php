<?php

namespace App\Http\Controllers\Admin\Odoo\Purchases;

use App\Http\Controllers\Controller;
use App\Repositories\DirectSupply\DirectSupplyRepository;
use App\Services\DirectSupply\ClosedBooks;
use App\Services\DirectSupply\Support\SupplySwitches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The switches of the goods that suppliers send, and until which day the books are closed for their costs. */
class SwitchController extends Controller
{
    use SaysWhyNot;

    public function __construct(
        private readonly SupplySwitches $switches,
        private readonly ClosedBooks $closedBooks,
        private readonly DirectSupplyRepository $supply,
    ) {
    }

    public function index(): View
    {
        return view('admin-views.odoo.purchases.switches', [
            'switches' => array_combine(SupplySwitches::ALL, array_map(SupplySwitches::isOn(...), SupplySwitches::ALL)),
            'closed' => $this->supply->closedBooks(),
            'companies' => $this->supply->companies(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $wanted = [];
        foreach (SupplySwitches::ALL as $switch) {
            $wanted[$switch] = $request->boolean($switch);
        }

        return $this->done(fn () => $this->switches->save(wanted: $wanted), translate('switches_were_saved'));
    }

    public function close(Request $request): RedirectResponse
    {
        $asked = $request->validate(['closed_until' => ['required', 'date_format:Y-m-d', 'before:today'], 'legal_entity_id' => ['nullable', 'integer', Rule::exists('legal_entities', 'id')]]);

        return $this->done(fn () => $this->closedBooks->close(companyId: isset($asked['legal_entity_id']) ? (int) $asked['legal_entity_id'] : null, until: $asked['closed_until'], adminId: $this->adminId()), translate('books_were_closed'));
    }
}
