<?php

namespace App\Platform\Identity\Http\Requests;

use Illuminate\Http\Request;

/** The fields the mobile app sends about itself when signing in. Ignored on the web. */
final class DeviceFields
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'device_name' => ['nullable', 'string', 'max:120'],
            'platform' => ['nullable', 'in:android,ios'],
            'push_token' => ['nullable', 'string', 'max:4096'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @return array<string, mixed> */
    public static function from(Request $request): array
    {
        return [
            'name' => $request->input('device_name'),
            'platform' => $request->input('platform'),
            'push_token' => $request->input('push_token'),
            'app_version' => $request->input('app_version'),
        ];
    }
}
