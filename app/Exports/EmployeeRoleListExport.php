<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class EmployeeRoleListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.employee-role-list', ['data' => $this->data]);
    }
}
