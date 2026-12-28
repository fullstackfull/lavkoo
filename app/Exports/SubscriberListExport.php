<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class SubscriberListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.subscriber-list', ['data' => $this->data]);
    }
}
