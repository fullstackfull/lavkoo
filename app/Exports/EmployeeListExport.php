<?php

namespace App\Exports;

use App\Services\Documents\SheetPicture;
use Illuminate\Contracts\View\View;

class EmployeeListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.employee-list', ['data' => $this->data]);
    }

    /** @return list<SheetPicture> */
    protected function pictures(): array
    {
        return $this->data['employees']->values()->map(static fn (object $employee): SheetPicture => new SheetPicture(
            name: $employee->name,
            stored: $employee->image_full_url,
            folder: 'admin',
            otherwise: 'assets/back-end/img/employee.png',
        ))->all();
    }
}
