<?php

namespace App\Pipelines;

use App\Enums\RegistrationState;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Redis;
use Illuminate\Validation\ValidationException;

use function Symfony\Component\Clock\now;

class DriverCredentialPipe
{
    public function handle($token, Closure $next)
    {
        $data = json_decode(Redis::get("reg:step:$token"), true);
                
        if (!$data) {
            throw ValidationException::withMessages([
                'registration' => __('Incomplete registration: main information is missing.'),
            ]);
        }

        $credentials = $data['credentials'];
        
        // Check if phone is verified before allowing completion
        if (empty($data['is_verified'])) {
            throw ValidationException::withMessages([
                'registration' => __('Phone verification is required before completing registration.'),
            ]);
        }
        
        foreach (RegistrationState::getRequiredSteps() as $step) {
            if (empty($data[$step])) {
                $missingSteps[] = $step;
            }
        }

        if (!empty($missingSteps)) {
            throw ValidationException::withMessages([
                'registration' => __('Missing required registration steps: ') . implode(', ', $missingSteps),
            ]);
        }

         $user = User::updateOrCreate(
            ['phone' => $credentials['phone'],'phone_code' => $credentials['phone_code']],
            [
                'name'       => $credentials['name'],
                'email'      => $credentials['email'],
                'phone_code' => $credentials['phone_code'],
                'phone'      => $credentials['phone'],
                'password'   => $credentials['password'],
                'user_type'  => UserType::DRIVER,
                'locale'     => $credentials['locale'],
                'status'     => UserStatus::PENDING,
                'is_active'  => true,
                'phone_verified_at' => now(),
            ]
        );
        
        if (!empty($credentials['avatar'])) {
            $avatars = is_array($credentials['avatar'])
                ? $credentials['avatar']
                : ['avatar' => $credentials['avatar']];

            foreach ($avatars as $option => $uuid) {
                $user->syncMedia($uuid, $option);
            }
        }

        return $next([
            'token'     => $token,
            'data'      => $data,
            'userId'    => $user->id
        ]);
    }
}