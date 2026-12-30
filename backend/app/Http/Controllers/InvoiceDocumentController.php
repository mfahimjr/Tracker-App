<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadInvoiceDocumentsRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\Invoice;
use App\Support\DirectoryTrash;
use App\Support\InvoiceFolders;
use App\Support\UploadBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * tracker-2-phase4-directories, requirement 11. Invoice files are Documents in Finance/Invoices/{number}. Managers
 * only, through the same FinancePolicy as the invoice. A cancelled invoice keeps its files and may still receive them.
 */
class InvoiceDocumentController extends Controller
{
    public function index(Invoice $invoice): AnonymousResourceCollection
    {
        $this->authorize('view', $invoice);

        return DocumentResource::collection(
            $invoice->documents()->with(['currentVersion.uploader:id,name', 'tags'])->orderBy('name_key')->get()
        );
    }

    public function store(UploadInvoiceDocumentsRequest $request, Invoice $invoice, InvoiceFolders $folders, UploadBatch $batch): JsonResponse
    {
        $folder = $folders->for($invoice, $request->user());

        return response()->json(['results' => $batch->run($request, $folder, $request->user(), ['invoice_id' => $invoice->id])]);
    }

    /** Detaching moves the file to the Trash (requirement 11.1). */
    public function destroy(Request $request, Invoice $invoice, Document $document, DirectoryTrash $trash): JsonResponse
    {
        $this->authorize('update', $invoice);
        abort_if($document->invoice_id !== $invoice->id, 404);
        $trash->trashDocument($document, $request->user());

        return response()->json(['data' => ['documents' => 1]]);
    }
}
