<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Wallet;

use App\Enums\WalletTransactionType;
use App\Filter\WalletFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Admin\Wallet\TransactionRequest;
use App\Http\Resources\Api\Dashboard\Admin\Wallet\TransactionResource;
use App\Http\Resources\Api\Dashboard\Admin\Wallet\WalletResource;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\Services\General\WalletService;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    /**
     * List all wallets for admin
     */
    public function index(WalletFilter $filters)
    {
        $wallets = Wallet::query()
            ->filter($filters)
            ->with('user')
            ->orderByDesc('balance')
            ->paginate(request('per_page', 15));

        WalletResource::wrap('wallets');

        return json(WalletResource::collection($wallets)->response()->getData(true), __('Wallets retrieved successfully'));
    }

    /**
     * Show specific wallet with transactions by wallet ID
     */
    public function show($id)
    {
        $wallet = Wallet::with('user')->findOrFail($id);

        $transactions = $wallet->transactions()
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        return json([
            'wallet'       => WalletResource::make($wallet),
            'transactions' => TransactionResource::collection($transactions)->response()->getData(true),
        ], __('Wallet retrieved successfully'));
    }

    /**
     * Show specific wallet with transactions by user ID
     */
    public function showByUser($userId)
    {
        $wallet = Wallet::with('user')->where('user_id', $userId)->firstOrFail();

        $transactions = $wallet->transactions()
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        return json([
            'wallet'       => WalletResource::make($wallet),
            'transactions' => TransactionResource::collection($transactions)->response()->getData(true),
        ], __('Wallet retrieved successfully'));
    }

    /**
     * Create a manual transaction (deposit or withdrawal) for a user's wallet
     */
    public function createTransaction(TransactionRequest $request)
    {
        $validated = $request->validated();

        try {
            DB::beginTransaction();

            // Find the user
            $user = User::findOrFail($validated['user_id']);

            // Initialize wallet service for the user
            $walletService = WalletService::make($user);

            // Get transaction type
            $type = WalletTransactionType::from($validated['type']);
            $amount = $validated['amount'];
            $reference = $validated['reference'];
            $note = $validated['note'] ?? 'Manual transaction by admin: ' . (auth('sanctum')->user()?->name ?? 'Unknown');

            // Perform the transaction based on type
            if ($type === WalletTransactionType::DEPOSIT) {
                $transaction = $walletService->deposit(
                    amount: $amount,
                    type: WalletTransactionType::DEPOSIT,
                    status: 'completed',
                    reference: $reference,
                    note: $note
                );
                $message = __('Deposit transaction completed successfully');
            } else {
                $transaction = $walletService->withdrawal(
                    amount: $amount,
                    type: WalletTransactionType::WITHDRAWAL,
                    status: 'completed',
                    reference: $reference,
                    note: $note
                );
                $message = __('Withdrawal transaction completed successfully');
            }

            dispatch(function () use ($transaction, $type) {
                notifySafely($transaction->user, new GeneralNotification(NotificationMessages::transaction($transaction, $type)));
            })->afterResponse();

            DB::commit();

            return json([
                'transaction' => TransactionResource::make($transaction),
                'wallet' => WalletResource::make($walletService->getWallet()),
            ], $message, 'success', 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Transaction failed: ') . $e->getMessage(), 'fail', 400);
        }
    }
}
