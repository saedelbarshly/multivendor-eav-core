<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Wallet;

use App\Http\Controllers\Controller;
use App\Services\General\WalletService;
use App\Http\Resources\Api\Dashboard\Vendor\Wallet\WalletResource;
use App\Http\Resources\Api\Dashboard\Vendor\Wallet\TransactionResource;

class WalletController extends Controller
{
    protected WalletService $walletService;
    public function __construct(WalletService $walletService)
    {
        $this->walletService = $walletService;
    }

    public function index()
    {
        $wallet = $this->walletService->getWallet();

        $transactions = $wallet->transactions()
            ->orderByDesc('created_at')
            ->paginate(request('per_page', 15));

        TransactionResource::wrap('transactions');

        return json([
            'wallet'        => WalletResource::make($wallet),
            'transactions' => TransactionResource::collection($transactions)->response()->getData(true),
        ], __('Wallet retrieved successfully'));
    }
}
