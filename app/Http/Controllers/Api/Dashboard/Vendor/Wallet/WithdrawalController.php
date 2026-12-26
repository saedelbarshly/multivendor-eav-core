<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Wallet;

use App\Filter\WithdrawFilter;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use App\Notifications\GeneralNotification;
use App\Services\General\WithdrawalService;
use App\Services\General\NotificationMessages;
use App\Http\Resources\Api\Dashboard\Vendor\Wallet\WithdrawalResource;
use App\Http\Requests\Api\Dashboard\Vendor\Wallet\CreateWithdrawalRequest;

class WithdrawalController extends Controller
{
    protected function getWithdrawalService(): WithdrawalService
    {
        return WithdrawalService::make(auth('api')->user());
    }

    /**
     * Display a listing of withdrawal requests.
     */
    public function index(WithdrawFilter $filter): JsonResponse
    {
        $withdrawals = $this->getWithdrawalService()->list(auth('api')->user(), $filter);

        WithdrawalResource::wrap('withdrawals');

        return json(
            WithdrawalResource::collection($withdrawals)
                ->response()
                ->getData(true),
            trans('Withdrawal requests retrieved successfully')
        );
    }

    /**
     * Store a newly created withdrawal request.
     */
    public function store(CreateWithdrawalRequest $request): JsonResponse
    {
        try {
            $withdrawal = $this->getWithdrawalService()->create(
                auth('api')->user(),
                $request->amount,
                $request->bank_id,
                $request->iban
            );

            dispatch(function () use ($withdrawal) {
                notifySafely(supervisors(), new GeneralNotification(NotificationMessages::adminWithdrawalRequest($withdrawal)));
            })->afterResponse();

            return json(
                WithdrawalResource::make($withdrawal),
                trans('Withdrawal request created successfully. Amount has been held.')
            );
        } catch (\Exception $e) {
            return json(null, $e->getMessage(), 'fail', 400);
        }
    }

    /**
     * Display the specified withdrawal request.
     */
    public function show(int $id): JsonResponse
    {
        try {
            $withdrawal = $this->getWithdrawalService()->show($id, auth('api')->user());

            return json(
                WithdrawalResource::make($withdrawal),
                trans('Withdrawal request retrieved successfully')
            );
        } catch (\Exception $e) {
            return json(null, $e->getMessage(), 404);
        }
    }
}
