<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Wallet;

use App\Filter\WithdrawFilter;
use App\Enums\WithdrawalStatus;
use App\Models\WithdrawalRequest;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use App\Services\General\WalletService;
use App\Notifications\GeneralNotification;
use App\Services\General\WithdrawalService;
use App\Services\General\NotificationMessages;
use App\Http\Resources\Api\Dashboard\Admin\Wallet\WithdrawalResource;
use App\Http\Requests\Api\Dashboard\Admin\Withdrawal\UpdateWithdrawalRequest;

class WithdrawalController extends Controller
{
    /**
     * Display a listing of withdrawal requests.
     */
    public function index(WithdrawFilter $filter): JsonResponse
    {
        $withdrawals = WithdrawalRequest::query()
            ->filter($filter)
            ->with(['user', 'approvedBy'])
            ->orderByDesc('created_at')
            ->paginate(15);

        WithdrawalResource::wrap('withdrawals');

        return json(
            WithdrawalResource::collection($withdrawals)
                ->response()
                ->getData(true),
            trans('Withdrawal requests retrieved successfully')
        );
    }

    /**
     * Display the specified withdrawal request.
     */
    public function show(int $id): JsonResponse
    {
        $withdrawal = WithdrawalRequest::with(['user', 'approvedBy', 'transaction'])
            ->findOrFail($id);

        return json(
            WithdrawalResource::make($withdrawal),
            trans('Withdrawal request retrieved successfully')
        );
    }

    /**
     * Update the specified withdrawal request (approve/reject).
     */
    public function update(UpdateWithdrawalRequest $request, int $id): JsonResponse
    {
        try {
            $withdrawal = WithdrawalRequest::findOrFail($id);
            $admin = auth('api')->user();

            // Get wallet service for the vendor
            $walletService = new WalletService($withdrawal->user);
            $withdrawalService = new WithdrawalService($walletService);

            if ($request->status === WithdrawalStatus::APPROVED->value) {
                $withdrawal = $withdrawalService->approve($withdrawal, $admin, $request->admin_note);
                $message = trans('Withdrawal request approved successfully');
            } else {
                $withdrawal = $withdrawalService->reject($withdrawal, $admin, $request->admin_note);
                $message = trans('Withdrawal request rejected successfully');
            }

            dispatch(function () use ($withdrawal) {
                notifySafely($withdrawal->user, new GeneralNotification(NotificationMessages::vendorWithdrawalRequest($withdrawal)));
            })->afterResponse();
            
            return json(
                WithdrawalResource::make($withdrawal->load(['user', 'approvedBy', 'transaction'])),
                $message
            );

        } catch (\Exception $e) {
            return json(null, $e->getMessage(), 400);
        }
    }
}
