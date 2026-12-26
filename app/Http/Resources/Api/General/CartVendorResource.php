<?php

namespace App\Http\Resources\Api\General;

use App\Enums\ClientCreditStatus;
use App\Enums\DeferredInvoiceStatus;
use App\Models\ClientCredit;
use App\Models\DeferredInvoice;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class CartVendorResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id'          => @$this->id,
            'name'        => @$this->merchant?->name,
            'description' => @$this->merchant?->description,
            'logo'        => @$this->merchant?->logo,
            'banner'      => @$this->merchant?->banner,
            'rate'        => @$this->avg_rate,
            'is_deferred_payment_avalibe' => $this->isDeferredPaymentAvailable($request),
            'location'    => LocationResource::make($this->location),
        ];
    }

    /**
     * Check if deferred payment is available for this vendor
     */
    private function isDeferredPaymentAvailable($request): bool
    {
        // Get authenticated user from request
        $user = $request->user('api');
        
        if (!$user) {
            return false;
        }

        // Get user's accepted deferred invoice
        $deferredInvoice = DeferredInvoice::where('user_id', $user->id)
            ->where('status', DeferredInvoiceStatus::ACCEPTED)
            ->first();

        if (!$deferredInvoice) {
            return false;
        }

        // Check if there's an active, non-expired, pending credit for this vendor with available balance
        $credit = ClientCredit::where('deferred_invoice_id', $deferredInvoice->id)
            ->where('vendor_id', $this->id)
            ->where('is_active', 1)
            ->where('status', ClientCreditStatus::PENDING)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhereDate('expires_at', '>=', now()->toDateString());
            })
            ->first();

        if (!$credit) {
            return false;
        }

        // Check if there's available credit balance
        $availableCredit = $credit->credit_limit - $credit->used_credit;
        
        return $availableCredit > 0;
    }
}
