<?php

namespace App\Pipelines;

use App\Models\Device;
use App\Models\Driver;
use Closure;

class DriverDocumentPipe
{
    public function handle($context, Closure $next)
    {
        $documents = $context['data']['documents'];

        $driver = Driver::updateOrCreate(
            ['user_id' => $context['userId']],
            [
                'plate_number' => $documents['plate_number'],
                'iban'         => $documents['iban'] ?? null,
            ]
        );

        $mediaFields = ['national_id', 'license', 'vehicle_registration', 'vehicle_image'];

        foreach ($mediaFields as $field) {
            if (!empty($documents[$field])) {
                // Normalize: wrap a plain string UUID into an array so foreach always works
                $items = is_array($documents[$field])
                    ? $documents[$field]
                    : [$field => $documents[$field]];

                foreach ($items as $option => $uuid) {
                    $driver->syncMedia($uuid, $option);
                }
            }
        }


        Device::updateOrCreate(
            ['user_id' => $context['userId']],
            [
                'device_token' => $context['data']['device_token'],
                'device_type'  => $context['data']['device_type'],
                'agent_token'  => $context['data']['agent_token'],
            ]
        );

        return $next($context);
    }
}
