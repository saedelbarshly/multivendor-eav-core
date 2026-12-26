<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\DeferredInvoice;

use App\Enums\DeferredInvoiceStatus;
use App\Filter\ClientCreditFilter;
use App\Filter\DeferredInvoiceFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Admin\DeferredInvoice\RejectDeferredInvoiceRequest;
use App\Http\Resources\Api\Dashboard\Admin\DeferredInvoice\CreditResource;
use App\Http\Resources\Api\Dashboard\Admin\DeferredInvoice\DeferredInvoiceResource;
use App\Models\ClientCredit;
use App\Models\DeferredInvoice;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;

class DeferredInvoiceController extends Controller
{
    /**
     * Display a listing of deferred invoices
     */
    public function index(DeferredInvoiceFilter $filter)
    {
        $invoices = DeferredInvoice::with('user')
            ->filter($filter)
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        DeferredInvoiceResource::wrap('deferred_invoices');
        return json(DeferredInvoiceResource::collection($invoices)->response()->getData(true), __('Deferred invoices retrieved successfully'));
    }

    /**
     * Accept a deferred invoice
     */
    public function accept($id)
    {
        $invoice = DeferredInvoice::findOrFail($id);
        
        if ($invoice->status === DeferredInvoiceStatus::ACCEPTED) {
            return json(null, __('Invoice is already accepted'), 400);
        }
        
        $invoice->status = DeferredInvoiceStatus::ACCEPTED;
        $invoice->save();
        notifySafely($invoice->user, new GeneralNotification(NotificationMessages::deferredInvoicesStatus($invoice)));
        
        return json(DeferredInvoiceResource::make($invoice), __('Deferred invoice accepted successfully'));
    }

    /**
     * Reject a deferred invoice
     */
    public function reject(RejectDeferredInvoiceRequest $request, $id)
    {
        $invoice = DeferredInvoice::findOrFail($id);
        
        if ($invoice->status === DeferredInvoiceStatus::REJECTED) {
            return json(null, __('Invoice is already rejected'), 400);
        }
        
        $invoice->status = DeferredInvoiceStatus::REJECTED;
        $invoice->rejection_note = $request->rejection_note;
        $invoice->save();

        notifySafely($invoice->user, new GeneralNotification(NotificationMessages::deferredInvoicesStatus($invoice)));
        
        return json(DeferredInvoiceResource::make($invoice), __('Deferred invoice rejected successfully'));
    }

    /**
     * Display the specified deferred invoice
     */
    public function show($id)
    {
        $invoice = DeferredInvoice::with('user')->findOrFail($id);
        return json(DeferredInvoiceResource::make($invoice), __('Deferred invoice retrieved successfully'));
    }

    /**
     * Get all credits for a deferred invoice
     */
    public function credits(ClientCreditFilter $filter, $id)
    {
        $invoice = DeferredInvoice::findOrFail($id);
        
        $credits = ClientCredit::where('deferred_invoice_id', $invoice->id)
            ->with('vendor')
            ->filter($filter)
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        CreditResource::wrap('credits');
        return json(CreditResource::collection($credits)->response()->getData(true), __('Credits retrieved successfully'));
    }
}
