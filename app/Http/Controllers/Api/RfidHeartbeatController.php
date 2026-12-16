<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RfidHeartbeatController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_uid' => ['required', 'string', 'max:100'],
            'wifi_status' => ['nullable', 'string', 'max:50'],
            'wifi_rssi' => ['nullable', 'integer', 'between:-120,50'],
            'local_ip' => ['nullable', 'string', 'max:45'],
            'rfid_status' => ['nullable', 'string', 'max:50'],
            'lcd_status' => ['nullable', 'string', 'max:50'],
            'buzzer_status' => ['nullable', 'string', 'max:50'],
            'firmware' => ['nullable', 'string', 'max:100'],
            'last_error' => ['nullable', 'string', 'max:255'],
        ]);

        $checkpoint = $request->attributes->get('rfid_checkpoint');

        if (! $checkpoint) {
            return response()->json([
                'message' => 'Reader device is not registered.',
                'status' => 'not_registered',
            ], 422);
        }

        $status = $checkpoint->status === 'active' ? 'online' : 'inactive_checkpoint';
        $message = $checkpoint->status === 'active'
            ? 'Reader heartbeat received.'
            : 'Reader heartbeat received, but checkpoint is inactive.';

        $diagnostics = $this->diagnosticsFrom($data);

        $updates = [
            'reader_last_seen_at' => now(config('app.timezone')),
            'reader_last_ip' => $request->ip(),
            'reader_last_status' => $status,
            'reader_last_message' => $message,
        ];

        if ($diagnostics !== []) {
            $updates['reader_diagnostics'] = $diagnostics;
        }

        $checkpoint->update($updates);

        return response()->json([
            'message' => $message,
            'status' => $status,
            'checkpoint' => $checkpoint->only(['id', 'code', 'name', 'location', 'device_uid']),
        ], $checkpoint->status === 'active' ? 200 : 409);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function diagnosticsFrom(array $data): array
    {
        $diagnostics = [];

        foreach ([
            'wifi_status',
            'wifi_rssi',
            'local_ip',
            'rfid_status',
            'lcd_status',
            'buzzer_status',
            'firmware',
            'last_error',
        ] as $key) {
            if (array_key_exists($key, $data) && filled($data[$key])) {
                $diagnostics[$key] = $data[$key];
            }
        }

        return $diagnostics;
    }
}
