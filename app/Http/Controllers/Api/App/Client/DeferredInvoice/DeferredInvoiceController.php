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
use App\Models\Payment;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\Context\Payment\PaymentFactory;
use App\Enums\ClientCreditStatus;
use App\Enums\PaymentStatus;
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
        $invoice = DeferredInvoice::findOrFail($id);

        $credits = ClientCredit::where('deferred_invoice_id', $invoice->id)
            ->with('vendor')
            ->filter($filter)
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        CreditResource::wrap('credits');
        return json(CreditResource::collection($credits)->response()->getData(true), __('Credits retrieved successfully'));
    }

    /**
     * Pay a client credit online
     */
    public function payCredit(PayCreditRequest $request, int $creditId): JsonResponse
    {
        try {
            DB::beginTransaction();

            $user = Auth::user();

            // Find the credit, locked so two requests cannot pay it at the same time
            $credit = ClientCredit::with(['client', 'vendor', 'deferredInvoice'])
                ->lockForUpdate()
                ->findOrFail($creditId);

            // Verify the credit belongs to the authenticated user
            if ($credit->client_id !== $user->id) {
                DB::rollBack();
                return json(null, __('Unauthorized access to this credit'), 'fail', 403);
            }

            // Check if credit is already paid
            if ($credit->status === ClientCreditStatus::PAID) {
                DB::rollBack();
                return json(null, __('This credit has already been paid'), 'fail', 400);
            }

            // Check if credit has used amount to pay
            if ($credit->used_credit <= 0) {
                DB::rollBack();
                return json(null, __('No amount to pay for this credit'), 'fail', 400);
            }

            // Create payment record
            $payment = Payment::create([
                'user_id' => $user->id,
                'deferred_invoice_id' => $credit->deferred_invoice_id,
                'payable_type' => ClientCredit::class,
                'payable_id' => $credit->id,
                'payment_method' => $request->payment_method,
                'payment_status' => PaymentStatus::NOT_PAID,
                'total' => $credit->used_credit,
                'paid_amount' => $credit->used_credit,
            ]);

            // Paying the payment record marks it as paid, and then the credit
            $paymentContext = PaymentFactory::make($request->payment_method);
            $paymentResult = $paymentContext->pay($payment);

            if (!$paymentResult) {
                DB::rollBack();
                return json(null, __('Payment processing failed'), 'fail', 400);
            }

            DB::commit();

            return json([
                'payment' => $payment->fresh(),
                'credit' => CreditResource::make($credit->fresh()),
            ], __('Credit payment initiated successfully'));

        } catch (\Exception $exception) {
            DB::rollBack();
            return json(null, __('Failed to process credit payment') . ': ' . $exception->getMessage(), 'fail', 500);
        }
    }
}
