<?php

namespace App\Http\Controllers\Api\App\Client\DeferredInvoice;

use App\Enums\DeferredInvoiceStatus;
use App\Filter\ClientCreditFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\App\DeferredInvoice\CreateDeferredInvoiceRequest;
use App\Http\Requests\Api\App\DeferredInvoice\PayCreditRequest;
use App\Http\Requests\Api\App\DeferredInvoice\UpdateIdentifyRequest;
use App\Http\Resources\Api\App\DeferredInvoice\CreditResource;
use App\Http\Resources\Api\App\DeferredInvoice\DeferredInvoiceResource;
use App\Models\ClientCredit;
use App\Models\DeferredInvoice;
use App\Notifications\GeneralNotification;
use App\Services\General\DeferredPaymentService;
use App\Services\General\NotificationMessages;
use App\Services\General\PaymentService;
use App\Enums\ClientCreditStatus;
use App\Enums\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Media\Models\Media;
use Modules\Media\Services\MediaService;


class DeferredInvoiceController extends Controller
{
    /**
     * Display the user's deferred invoice.
     */
    public function index(): JsonResponse
    {
        $user = Auth::user();

        $invoice = DeferredInvoice::where('user_id', $user->id)->first();

        if (!$invoice) {
            return json(null, __('No deferred invoice found'), 'fail', 404);
        }

        return json(DeferredInvoiceResource::make($invoice), __('Deferred invoice retrieved successfully'));
    }

    /**
     * Store or update deferred invoice.
     * Creates new invoice if none exists or if previous was rejected.
     * Updates existing invoice if status is rejected.
     */
    public function store(CreateDeferredInvoiceRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $user = auth('api')->user();


            // Check if user already has a deferred invoice
            $existingInvoice = DeferredInvoice::where('user_id', $user->id)->first();

            if ($existingInvoice) {
                // Only allow update if status is rejected
                if ($existingInvoice->status !== DeferredInvoiceStatus::REJECTED) {
                    DB::rollBack();
                    return json(null, __('You already have a deferred invoice request'), 'fail', 400);
                }

                // Update existing rejected invoice
                $existingInvoice->update([
                    'phone_code' => $request->phone_code,
                    'phone' => $request->phone,
                    'status' => DeferredInvoiceStatus::PENDING,
                    'notes' => $request->notes,
                    'rejection_note' => null, // Clear previous rejection note
                ]);

                DB::commit();
                notifySafely(supervisors(), new GeneralNotification(NotificationMessages::deferredInvoicesStatus($existingInvoice)));

                return json(DeferredInvoiceResource::make($existingInvoice->fresh()), __('Deferred invoice updated successfully'));
            }

            // Create new invoice
            $invoice = DeferredInvoice::create([
                'user_id' => $user->id,
                'phone_code' => $request->phone_code,
                'phone' => $request->phone,
                'status' => DeferredInvoiceStatus::PENDING,
                'notes' => $request->notes,
            ]);

            DB::commit();
            notifySafely(supervisors(), new GeneralNotification(NotificationMessages::deferredInvoicesStatus($invoice)));

            return json(DeferredInvoiceResource::make($invoice->fresh()), __('Deferred invoice created successfully'));
        } catch (\Exception $exception) {
            DB::rollBack();
            return json(null, __('Failed to process deferred invoice') . ': ' . $exception->getMessage(), 'fail', 500);
        }
    }

    /**
     * Update identification document for deferred invoice.
     */
    public function updateIdentify(UpdateIdentifyRequest $request): JsonResponse
    {
        $user = Auth::user();

        $invoice = DeferredInvoice::where('user_id', $user->id)->first();

        if (!$invoice) {
            return json(null, __('Deferred invoice not found'), 'fail', 404);
        }

        $name = MediaService::uploadImg($request->file('identify'));
        $info = MediaService::getMediaInfo($name, 'images');
        $media = Media::create([
            'name'      => $name,
            'type'      => $info['type'],
            'path'      => 'images',
            'size'      => $info['size'],
            'extension' => $info['extension'],
        ]);
        $invoice->syncMedia($media->id, 'identity');

        return json(DeferredInvoiceResource::make($invoice), __('Identification updated successfully'));
    }


     /**
     * Get all credits for a deferred invoice
     */
    public function credits(ClientCreditFilter $filter, $id)
    {
        $invoice = DeferredInvoice::where('user_id', Auth::id())->findOrFail($id);

        $credits = ClientCredit::where('deferred_invoice_id', $invoice->id)
            ->with('vendor')
            ->filter($filter)
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        CreditResource::wrap('credits');
        return json(CreditResource::collection($credits)->response()->getData(true), __('Credits retrieved successfully'));
    }

    /**
     * Repay the completed orders on a credit
     */
    public function payCredit(PayCreditRequest $request, DeferredPaymentService $deferred, PaymentService $payments, int $creditId): JsonResponse
    {
        try {
            $credit = ClientCredit::findOrFail($creditId);

            // Verify the credit belongs to the authenticated user
            if ($credit->client_id !== Auth::id()) {
                return json(null, __('Unauthorized access to this credit'), 'fail', 403);
            }

            if ($credit->status === ClientCreditStatus::PAID) {
                return json(null, __('This credit has already been paid'), 'fail', 400);
            }

            // Check if credit has used amount to pay
            if ($credit->used_credit <= 0) {
                return json(null, __('No amount to pay for this credit'), 'fail', 400);
            }

            if ($credit->payableAmount() <= 0) {
                return json(null, __('You can repay an order after it is completed.'), 'fail', 400);
            }

            // Two requests at the same moment both get here. The second payment
            // fails when it is confirmed, because the orders are already repaid.
            $payment = $deferred->createRepayment($credit, PaymentMethod::from($request->payment_method));
            $result = $payments->start($payment);

            if ($result->isFailed()) {
                return json(null, $result->reason, 'fail', 400);
            }

            return json([
                'payment' => $payment->fresh(),
                'credit' => CreditResource::make($credit->fresh()),
            ], __('Credit payment initiated successfully'));
        } catch (\Exception $exception) {
            return json(null, __('Failed to process credit payment') . ': ' . $exception->getMessage(), 'fail', 500);
        }
    }
}
