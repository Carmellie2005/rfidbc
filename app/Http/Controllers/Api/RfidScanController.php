<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Checkpoint;
use App\Models\Guard;
use App\Models\PatrolLog;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class RfidScanController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        if ($request->isMethod('get') && ! $this->hasScanPayload($request)) {
            return response()->json([
                'message' => 'RFID endpoint is ready. Send rfid_uid and device_uid as query parameters or JSON fields.',
                'example_get' => url('/api/rfid-scan?rfid_uid=F33C8D37&device_uid=ESP32-IT-01'),
                'example_post' => [
                    'rfid_uid' => 'F33C8D37',
                    'device_uid' => 'ESP32-IT-01',
                ],
            ]);
        }

        $request->merge($this->normalizedHardwarePayload($request));

        $data = $request->validate([
            'rfid_uid' => ['required', 'string', 'max:100'],
            'device_uid' => ['required', 'string', 'max:100'],
            'scanned_at' => ['nullable', 'date'],
        ]);

        $rfidUid = strtoupper(trim($data['rfid_uid']));
        $checkpointToken = $data['device_uid'];
        $scannedAt = filled($data['scanned_at'] ?? null)
            ? Carbon::parse($data['scanned_at'])->timezone(config('app.timezone'))
            : now(config('app.timezone'));

        $matchedGuard = Guard::with('user')->where('rfid_uid', $rfidUid)->first();
        $guard = $matchedGuard?->status === 'active' ? $matchedGuard : null;

        $matchedCheckpoint = $request->attributes->get('rfid_checkpoint');
        $checkpoint = $matchedCheckpoint?->status === 'active' ? $matchedCheckpoint : null;

        $requiresPasswordChange = (bool) $guard?->user?->must_change_password;
        $registeredActiveScan = (bool) ($guard && $checkpoint);
        $isValid = $registeredActiveScan && ! $requiresPasswordChange;
        $diagnostic = $this->scanDiagnostic($matchedGuard, $guard, $matchedCheckpoint, $checkpoint, $registeredActiveScan, $requiresPasswordChange);

        if (! $matchedGuard) {
            $message = 'RFID card is not registered to any guard. Scan rejected.';

            $this->markReaderSeen($matchedCheckpoint, $request, 'unregistered_rfid', $message);

            return response()->json([
                'message' => $message,
                'diagnostic' => $diagnostic,
                'status' => 'unregistered_rfid',
                'guard' => null,
                'checkpoint' => $checkpoint?->only(['id', 'code', 'name', 'location']),
            ], 422);
        }

        if ($isValid) {
            PatrolLog::where('guard_id', $guard->id)
                ->where('rfid_status', 'valid')
                ->whereIn('status', ['pending_face', 'pending_selfie', 'pending_checklist'])
                ->update([
                    'status' => 'expired',
                    'superseded_at' => now(),
                    'notes' => 'This pending checkpoint scan was replaced by a newer RFID checkpoint scan.',
                ]);
        }

        $patrolStatus = match (true) {
            $isValid => 'pending_selfie',
            $registeredActiveScan && $requiresPasswordChange => 'profile_incomplete',
            default => 'invalid',
        };

        $patrolLog = PatrolLog::create([
            'guard_id' => $matchedGuard->id,
            'checkpoint_id' => $matchedCheckpoint?->id,
            'rfid_uid' => $rfidUid,
            'checkpoint_code' => $matchedCheckpoint?->code ?? $checkpointToken,
            'rfid_status' => match ($patrolStatus) {
                'pending_selfie' => 'valid',
                'profile_incomplete' => 'profile_incomplete',
                default => 'invalid',
            },
            'status' => $patrolStatus,
            'scanned_at' => $scannedAt,
            'notes' => $diagnostic,
        ]);

        $this->markReaderSeen($matchedCheckpoint, $request, $patrolLog->status, $diagnostic);

        AuditLogger::record('rfid_scan_received', 'RFID scan received from checkpoint reader.', $patrolLog, [
            'rfid_uid' => $rfidUid,
            'checkpoint_token' => $checkpointToken,
            'device_uid' => $data['device_uid'] ?? null,
            'result' => $patrolLog->status,
            'diagnostic' => $diagnostic,
            'guard_id' => $matchedGuard?->id,
            'checkpoint_id' => $matchedCheckpoint?->id,
        ]);

        return response()->json([
            'message' => match (true) {
                $isValid => 'RFID scan accepted. Take the required area selfie.',
                $registeredActiveScan && $requiresPasswordChange => 'Change the temporary guard password before scanning checkpoints.',
                default => 'RFID scan recorded as invalid.',
            },
            'diagnostic' => $diagnostic,
            'patrol_log_id' => $patrolLog->id,
            'status' => $patrolLog->status,
            'guard' => $guard?->only(['id', 'name', 'employee_no']),
            'checkpoint' => $checkpoint?->only(['id', 'code', 'name', 'location']),
        ], match (true) {
            $isValid => 201,
            $registeredActiveScan && $requiresPasswordChange => 423,
            default => 422,
        });
    }

    private function hasScanPayload(Request $request): bool
    {
        return collect(['rfid_uid', 'uid', 'card_uid', 'card', 'rfid'])
            ->contains(fn ($key) => $request->filled($key));
    }

    private function normalizedHardwarePayload(Request $request): array
    {
        $payload = [];

        $rfidUid = $this->firstFilled($request, ['rfid_uid', 'uid', 'card_uid', 'card', 'rfid']);

        if ($rfidUid !== null) {
            $payload['rfid_uid'] = $rfidUid;
        }

        return $payload;
    }

    private function firstFilled(Request $request, array $keys): ?string
    {
        foreach ($keys as $key) {
            if ($request->filled($key)) {
                return (string) $request->input($key);
            }
        }

        return null;
    }

    private function scanDiagnostic(?Guard $matchedGuard, ?Guard $guard, ?Checkpoint $matchedCheckpoint, ?Checkpoint $checkpoint, bool $registeredActiveScan, bool $requiresPasswordChange): string
    {
        if ($registeredActiveScan && $requiresPasswordChange) {
            return 'Guard must change the temporary password before checkpoint scanning is accepted.';
        }

        if ($registeredActiveScan) {
            return 'RFID accepted by hardware API; awaiting area selfie.';
        }

        if (! $matchedGuard) {
            return 'RFID card is not assigned to any guard profile.';
        }

        if (! $guard) {
            return 'RFID card belongs to a guard profile, but that guard is inactive.';
        }

        if (! $matchedCheckpoint) {
            return 'Reader device or checkpoint code is not registered in the system.';
        }

        if (! $checkpoint) {
            return 'Reader device is registered, but the checkpoint is inactive.';
        }

        return 'RFID scan could not be accepted. Review guard, checkpoint, and device setup.';
    }

    private function markReaderSeen(?Checkpoint $checkpoint, Request $request, string $status, string $message): void
    {
        if (! $checkpoint) {
            return;
        }

        $checkpoint->update([
            'reader_last_seen_at' => now(config('app.timezone')),
            'reader_last_ip' => $request->ip(),
            'reader_last_status' => $status,
            'reader_last_message' => $message,
        ]);
    }

}
