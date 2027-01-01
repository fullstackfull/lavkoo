<?php

namespace App\Http\Controllers\Admin\Odoo\Documents;

use App\Enums\Odoo\DocumentState;
use App\Http\Controllers\Controller;
use App\Models\OdooDocument;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Documents\Desk\CopyOfAnInvoice;
use App\Services\Odoo\Documents\Desk\DocumentDesk;
use App\Services\Odoo\Documents\Recording\AsksAgain;
use App\Services\Odoo\Engine\Installation;
use App\Services\SalesChannels\Exceptions\ChannelPermissionDenied;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** The documents of the shop in Odoo: where each one stands and what holds it back. Nothing is written into Odoo from a request of a browser. */
class OdooDocumentController extends Controller
{
    public function __construct(private readonly DocumentDesk $desk, private readonly CopyOfAnInvoice $copy)
    {
    }

    public function index(Request $request, Installation $installation): View
    {
        if (!$this->desk->stands()) {
            return view('admin-views.odoo.documents.index', ['stands' => false]);
        }
        $state = DocumentState::tryFrom($request->string('state')->toString());
        $reason = $request->string('reason')->limit(64, '')->toString() ?: null;
        $orderId = $request->integer('order') ?: null;
        $documents = $this->desk->documents(state: $state, reason: $reason, orderId: $orderId);

        return view('admin-views.odoo.documents.index', [
            'stands' => true,
            'isOn' => $installation->isOn(),
            'counts' => $this->desk->counts(),
            'reasons' => $this->desk->reasons(),
            'documents' => $documents,
            'withCopy' => $documents->getCollection()->filter(fn (OdooDocument $document): bool => $this->copy->mayBeAskedFor($document))->pluck('id')->all(),
            'state' => $state,
            'reason' => $reason,
            'orderId' => $orderId,
        ]);
    }

    public function askAgain(int $document, Installation $installation, AsksAgain $asksAgain): RedirectResponse
    {
        $document = $this->documentOfThisEmployee($document);
        if (!$installation->isOn() || in_array($document->state, [DocumentState::Posted, DocumentState::Cancelled], true)) {
            SafeToast::warning(translate('odoo_document_is_not_asked_again'));

            return back();
        }
        $asksAgain->about($document);
        SafeToast::success(translate('odoo_document_is_asked_again'));

        return back();
    }

    public function copy(int $document): Response|RedirectResponse
    {
        $document = $this->documentOfThisEmployee($document);
        abort_unless($this->copy->mayBeAskedFor($document), 404);
        try {
            $paper = $this->copy->of($document);
        } catch (ChannelUnavailableException | ChannelPermissionDenied) {
            SafeToast::warning(translate('odoo_could_not_be_read_now'));

            return back();
        }
        if ($paper === null) {
            SafeToast::warning(translate('odoo_has_printed_no_paper_of_it'));

            return back();
        }

        return response($paper, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-' . $document->id . '.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Looked up here and not by the route: a route looks its row up before it is known which countries the employee was given. */
    private function documentOfThisEmployee(int $id): OdooDocument
    {
        return OdooDocument::query()->findOrFail($id);
    }
}
