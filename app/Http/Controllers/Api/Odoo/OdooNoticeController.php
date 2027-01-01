<?php

namespace App\Http\Controllers\Api\Odoo;

use App\Http\Controllers\Controller;
use App\Services\Odoo\Engine\Notices;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Where an automation rule of Odoo says that a record changed. The answer is the same whatever the notice says, and nothing it says is kept. */
class OdooNoticeController extends Controller
{
    public function __construct(private readonly Notices $notices)
    {
    }

    public function receive(Request $request, string $key): Response
    {
        $model = $request->json('_model');
        abort_unless($this->notices->hint(key: $key, model: is_string($model) ? $model : ''), 404);

        return response()->noContent();
    }
}
