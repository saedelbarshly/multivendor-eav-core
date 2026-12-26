<?php
namespace App\Context\Payment;

use App\Models\User;
use App\Strategy\Payment\IPayable;
use App\Exceptions\PaymentException;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Model;
use App\Strategy\Payment\IPaymentStrategy;

class PaymentContext
{
    private IPaymentStrategy $strategy;

    public function __construct(IPaymentStrategy $strategy)
    {
        $this->strategy = $strategy;
    }

    /**
     * Process payment for a payable entity
     * 
     * @param IPayable $payable
     * @return bool
     * @throws PaymentException
     */
    public function pay(IPayable $payable): bool
    {
        try {
            // Log payment initiation
            Log::info('Payment processing initiated', [
                'payable_type' => get_class($payable),
                'payable_id' => $payable instanceof Model ? $payable->id : null,
                'amount' => $payable->getPayableAmount(),
                'strategy' => get_class($this->strategy),
                'user_id' => $payable->getUser()->id,
            ]);

            // Pre-check validation
            if (!$this->strategy->preCheckPayment($payable)) {
                $reason = 'Payment pre-check failed';
                
                Log::warning('Payment pre-check failed', [
                    'payable_type' => get_class($payable),
                    'payable_id' => $payable instanceof Model ? $payable->id : null,
                    'strategy' => get_class($this->strategy),
                    'user_id' => $payable->getUser()->id,
                ]);
                
                $payable->onPaymentFailure($reason);
                return false;
            }

            // Process payment
            $this->strategy->processPayment($payable);
            
            // Log success
            Log::info('Payment processed successfully', [
                'payable_type' => get_class($payable),
                'payable_id' => $payable instanceof Model ? $payable->id : null,
                'amount' => $payable->getPayableAmount(),
                'strategy' => get_class($this->strategy),
            ]);
            
            return true;
            
        } catch (\Exception $e) {
            // Log detailed error
            Log::error('Payment processing failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'payable_type' => get_class($payable),
                'payable_id' => $payable instanceof Model ? $payable->id : null,
                'strategy' => get_class($this->strategy),
            ]);
            
            // Mark payable as failed
            $payable->onPaymentFailure($e->getMessage());
            
            // Re-throw as PaymentException
            throw new PaymentException('Payment failed: ' . $e->getMessage(), 0, $e);
        }
    }
}
