<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\DeferredInvoice;

use App\Enums\ClientCreditStatus;
use App\Filter\ClientCreditFilter;
use App\Filter\DeferredInvoiceFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Vendor\ClientCredit\AddCreditRequest;
use App\Http\Resources\Api\Dashboard\Vendor\DeferredInvoice\CreditResource;
use App\Http\Resources\Api\Dashboard\Vendor\DeferredInvoice\DeferredInvoiceResource;
use App\Models\ClientCredit;
use App\Models\DeferredInvoice;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DeferredInvoiceController extends Controller
{
    /**
     * Display a listing of accepted deferred invoices
     */
    public function index(DeferredInvoiceFilter $filter)
    {
        $invoices = DeferredInvoice::with('user')
            ->accepted()
            ->filter($filter)
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        DeferredInvoiceResource::wrap('deferred_invoices');
        return json(DeferredInvoiceResource::collection($invoices)->response()->getData(true), __('Deferred invoices retrieved successfully'));
    }

    /**
     * Display the specified deferred invoice
     */
    public function show($id)
    {
        $invoice = DeferredInvoice::accepted()
            ->with('user')
            ->findOrFail($id);

        return json(DeferredInvoiceResource::make($invoice), __('Deferred invoice retrieved successfully'));
    }

    /**
     * Get paginated credits for a deferred invoice
     */
    public function credits(ClientCreditFilter $filter, $id)
    {
        $vendor = Auth::user();

        $invoice = DeferredInvoice::accepted()->findOrFail($id);

        // Get paginated credits for this client from this vendor
        $credits = ClientCredit::where('client_id', $invoice->user_id)
            ->where('vendor_id', $vendor->id)
            ->filter($filter)
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        CreditResource::wrap('credits');
        return json(CreditResource::collection($credits)->response()->getData(true), __('Credits retrieved successfully'));
    }

    /**
     * Add credit to a client based on their accepted deferred invoice
     */
    public function addCredit(AddCreditRequest $request, $id)
    {
        try {
            DB::beginTransaction();

            $vendor = Auth::user();

            // Get the accepted deferred invoice
            $invoice = DeferredInvoice::accepted()->findOrFail($id);

            // Check if client already has an open credit from this vendor
            $existingCredit = ClientCredit::where('client_id', $invoice->user_id)
                ->where('vendor_id', $vendor->id)
                ->open()
                ->first();

            if ($existingCredit) {
                DB::rollBack();
                $statusLabel = $existingCredit->status->getLabel();
                return json(null, __('Client already has a :status credit from your store', ['status' => $statusLabel]), 'fail', 400);
            }

            // Create client credit
            $credit = ClientCredit::create([
                'deferred_invoice_id' => $invoice->id,
                'client_id' => $invoice->user_id,
                'vendor_id' => $vendor->id,
                'credit_limit' => $request->credit_limit,
                'used_credit' => 0,
                'is_active' => true,
                'expires_at' => now()->addDays(30),
                'notes' => $request->notes,
                'status' => ClientCreditStatus::ACTIVE,
            ]);

            // Send notification to client
            notifySafely($invoice->user, new GeneralNotification(NotificationMessages::newCredit($credit)));

            DB::commit();

            return json(CreditResource::make($credit), __('Credit added successfully'));

        } catch (\Exception $exception) {
            DB::rollBack();
            return json(null, __('Failed to add credit') . ': ' . $exception->getMessage(), 'fail', 500);
        }
    }

    /**
     * Toggle is_active status for a credit
     */
    public function toggleActive($creditId)
    {
        $vendor = Auth::user();

        // Find credit that belongs to this vendor
        $credit = ClientCredit::where('id', $creditId)
            ->where('vendor_id', $vendor->id)
            ->firstOrFail();

        $credit->is_active = !$credit->is_active;
        $credit->save();

        $status = $credit->is_active ? __('activated') : __('deactivated');

        return json(CreditResource::make($credit), __('Credit :status successfully', ['status' => $status]));
    }
}
