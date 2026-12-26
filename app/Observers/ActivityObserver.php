<?php

namespace App\Observers;

use App\Enums\UserType;
use App\Models\Activity;
use App\Models\FaqTranslation;
use App\Models\CityTranslation;
use App\Models\PageTranslation;
use App\Models\RoleTranslation;
use Modules\Media\Models\Media;
use App\Models\BrandTranslation;
use App\Models\CouponTranslation;
use App\Models\CountryTranslation;
use App\Models\CategoryTranslation;
use Illuminate\Support\Facades\Log;
use App\Models\PermissionTranslation;
use App\Models\FeatureTranslation;
use App\Models\FeatureValueTranslation;
use App\Models\Guest;
use App\Models\MerchantTranslation;
use App\Models\PackageTranslation;
use App\Models\ProductTranslation;
use App\Models\SliderTranslation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;


class ActivityObserver
{
    protected array $ignoredModels = [
        Activity::class,
        Media::class,
        DatabaseNotification::class,
        Guest::class,
        // Translation models
        BrandTranslation::class,
        CategoryTranslation::class,
        CityTranslation::class,
        CountryTranslation::class,
        CouponTranslation::class,
        FaqTranslation::class,
        FeatureTranslation::class,
        FeatureValueTranslation::class,
        PackageTranslation::class,
        PageTranslation::class,
        PermissionTranslation::class,
        ProductTranslation::class,
        MerchantTranslation::class,
        RoleTranslation::class,
        SliderTranslation::class,
    ];
    public function created(Model $model)
    {
        $this->log($model, 'created');
    }

    public function updated(Model $model)
    {
        $changes = [
            'old' => $model->getOriginal(),
            'new' => $model->getChanges(),
        ];

        // Remove sensitive fields
        $hidden = ['password', 'password_confirmation', 'current_password', 'remember_token'];
        foreach ($hidden as $field) {
            if (isset($changes['old'][$field])) {
                unset($changes['old'][$field]);
            }
            if (isset($changes['new'][$field])) {
                unset($changes['new'][$field]);
            }
        }

        $this->log($model, 'updated', $changes);
    }

    public function deleted(Model $model)
    {
        $this->log($model, 'deleted');
    }

    protected function log(Model $model, string $event, array $changes = [])
    {
        if (in_array(get_class($model), $this->ignoredModels, true)) {
            return;
        }

        try {
            if (auth('api')->check()) {
                $userId   = auth('api')->id() ?? 'unknown';
                $userName = auth('api')->user()->name ?? 'unknown';
                $userType = auth('api')->user()->user_type ?? 'unknown';
                $userInfo = "{$userId} ({$userName})";
            } else {
                $userId = null;
                $userName = 'system';
                $userType = 'system';
                $userInfo = 'system';
            }

            $ipAddress = request()->ip() ?? 'unknown';

            $message = sprintf(
                "[%s] %s %s (ID: %s) by User: %s from IP: %s",
                now()->toDateTimeString(),
                $event,
                class_basename($model),
                $model->getKey(),
                $userInfo,
                $ipAddress
            );
            if (!empty($changes)) {
                $message .= ' | Changes: ' . json_encode($changes, JSON_UNESCAPED_UNICODE);
            }

            // log to file
            // Log::channel('activity')->info($message);
            // log to database
            if (auth('api')->check()) {
                $user = auth('api')->user();

                if (in_array($user->user_type, [
                    UserType::ADMIN,
                    UserType::VENDOR,
                ], true)) {
                    $dashboard = $user->user_type === UserType::ADMIN ? 'admin' : 'vendor';

                    Activity::create([
                        'dashboard'  => $dashboard,
                        'event'      => $event,
                        'model'      => class_basename($model),
                        'model_id'   => $model->getKey(),
                        'user_id'    => $userId,
                        'user_name'  => $userName,
                        'user_type'  => $userType,
                        'ip_address' => $ipAddress,
                        'changes'    => $changes ?: null,
                    ]);
                }
            }
        } catch (\Exception $e) {
            // Silently fail to avoid breaking the application
            Log::error('Activity logging failed: ' . $e->getMessage());
        }


        // suspicious → log also to Slack
        // if ($event === 'deleted' || $this->isSuspicious($model, $changes)) {
        //     Log::channel('slack')->warning($message);
        // }
    }

    protected function isSuspicious(Model $model, array $changes): bool
    {
        if (
            $model instanceof \App\Models\User &&
            isset($changes['new']['role']) &&
            $changes['new']['role'] === 'admin'
        ) {
            return true;
        }

        return false;
    }
}
