<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Setting;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SettingRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        if ($this->instructions) {
            $this->validateInstructions();
        }

        return [
            "phone"                         => "nullable|numeric",
            "email"                         => "nullable|string",
            "facebook"                      => "nullable|url",
            "twitter"                       => "nullable|url",
            "youtube"                       => "nullable|url",
            "instagram"                     => "nullable|url",
            "snapchat"                      => "nullable|url",
            "whatsapp"                      => "nullable|string|max:250",
            'whatsapp_link'                 => 'nullable|active_url',

            'lat'                           => ['sometimes','nullable'],
            'lng'                           => ['sometimes','nullable'],
            'address'                       => ['sometimes','nullable'],


            'subscription_price'            => 'sometimes|numeric|min:1',
            'subscription_duration'         => 'sometimes|numeric|min:1',
            'commission'                    => 'sometimes|numeric|min:1|max:99',
            'vat'                           => 'sometimes|numeric|min:1',
            
            'wallet_min_withdrawal'         => 'sometimes|numeric|min:1',
            'wallet_max_withdrawal'         => 'sometimes|numeric|min:1',
            
            'online'                        => 'sometimes|in:0,1',
            'wallet'                        => 'sometimes|in:0,1',
            'cod'                           => 'sometimes|in:0,1',
            'max_debt'                      => 'sometimes|numeric|min:1',
            'return_period'                 => 'sometimes|numeric|min:1|max:14', 

            'price_per_km'                  => 'sometimes|numeric|min:1',
            'price_per_stop'                => 'sometimes|numeric|min:1',
            'fixed_fee'                     => 'sometimes|numeric|min:1',

            // days
            'withdrawal_attempt_interval'  => 'sometimes|numeric|min:1',
            'max_payment_delay'            => 'sometimes|numeric|min:1',
            'coupon_expiry'                => 'sometimes|numeric|min:1',
            // minutes
            'chat_auto_close'              => 'sometimes|numeric|min:1',
            // Subscriptions fees
            'merchant_monthly_subscription_fee' => 'sometimes|numeric|min:1',

        ];
    }

    protected function validateInstructions()
    {
        $requiredLanguages = config('translatable.locales');

        foreach ($requiredLanguages as $lang) {
            $this->validateLanguagePresent($lang);
            $this->validateLanguageNotEmpty($lang);
        }

        $this->validateLanguageConsistency();
    }

    protected function validateLanguagePresent(string $lang)
    {
        if (!isset($this->instructions[$lang])) {
            $this->throwValidationError("instructions {$lang} is required");
        }
    }

    protected function validateLanguageNotEmpty(string $lang)
    {
        if (empty($this->instructions[$lang])) {
            $this->throwValidationError("instructions {$lang} is required");
        }
    }

    protected function validateLanguageConsistency()
    {
        if (count($this->instructions['ar']) !== count($this->instructions['en'])) {
            $this->throwValidationError('instructions ar and en should be the same count');
        }
    }

    protected function throwValidationError(string $message)
    {
        throw new HttpResponseException(json(null, $message, 'fail', 422));
    }
}
