<?php

namespace App\Http\Controllers;

use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\PaymentLink;
use App\Support\Billplz;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Billplz payment links, the signed callback, and the payment simulator (master prompt section 13).
 */
class PaymentLinkController extends Controller
{
    public function store(Request $request, Invoice $invoice, Billplz $billplz): JsonResponse
    {
        $this->authorize('update', $invoice);
        $billplz->createLink($invoice, $request->user()->id);

        return (new InvoiceResource($this->detail($invoice)))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function refresh(PaymentLink $link, Billplz $billplz): InvoiceResource
    {
        $this->authorize('update', $link->invoice);
        $billplz->refresh($link);

        return new InvoiceResource($this->detail($link->invoice->refresh()));
    }

    /** Public callback from Billplz. Answers 200 for anything processed, 403 for a bad signature. */
    public function callback(Request $request, Billplz $billplz): JsonResponse
    {
        $outcome = $billplz->handleCallback($request->all());

        return response()->json(['outcome' => $outcome], $outcome === 'rejected' ? Response::HTTP_FORBIDDEN : Response::HTTP_OK);
    }

    /** Simulator page data. Only in simulator mode, and only the details a customer would see. */
    public function simulatorShow(string $bill, Billplz $billplz): JsonResponse
    {
        $link = $this->simulatorLink($bill, $billplz);
        $invoice = $link->invoice;

        return response()->json(['data' => [
            'bill_id' => $link->bill_id,
            'invoice_number' => $invoice->number,
            'client_name' => $invoice->client_name,
            'amount_sen' => $link->amount_sen,
            'status' => $link->status,
        ]]);
    }

    public function simulatorPay(string $bill, Billplz $billplz): JsonResponse
    {
        $link = $this->simulatorLink($bill, $billplz);
        $outcome = $link->status === 'pending' ? $billplz->simulatePayment($link) : 'already_paid';

        return response()->json(['data' => ['outcome' => $outcome, 'status' => $link->refresh()->status]]);
    }

    private function simulatorLink(string $bill, Billplz $billplz): PaymentLink
    {
        abort_if($billplz->mode() !== 'simulator', Response::HTTP_NOT_FOUND);

        return PaymentLink::query()->where('bill_id', $bill)->where('mode', 'simulator')->firstOrFail();
    }

    private function detail(Invoice $invoice): Invoice
    {
        return $invoice->load(['items', 'payments', 'project:id,name', 'creator:id,name', 'paymentLinks']);
    }
}
