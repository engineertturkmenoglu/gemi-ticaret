<?php

declare(strict_types=1);

namespace App\Http\Requests\Trips;

/**
 * JSON variant used by the offline capture app: the client UUID is mandatory so retries are safe.
 */
final class CaptureLoadRequest extends TruckLoadRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'client_uuid' => ['required', 'uuid']];
    }
}
