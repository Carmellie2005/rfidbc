<?php

namespace App\Services;

use App\Models\PatrolLog;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class OfflinePatrol
{
    private function __construct(
        public readonly Request $form,
        public readonly string $digest,
        public readonly Carbon $savedAt,
        private readonly array $scan,
    ) {
    }

    // Bind this browser's verification key to a real pending scan while online.
    // The sync endpoint never accepts a replacement key from the upload.
    public static function prepare(User $user, PatrolLog $log, string $spki): array
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split($spki, 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        $details = $key ? openssl_pkey_get_details($key) : false;
        if (! $details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] !== 2048) {
            throw ValidationException::withMessages(['public_key' => 'Invalid patrol signing key.']);
        }

        $scan = self::identity($user, $log);

        return [
            'scan' => $scan,
            'ticket' => Crypt::encryptString(json_encode([
                'purpose' => 'patrol-sync-v1',
                'scan' => $scan,
                'key' => $details['key'],
            ], JSON_THROW_ON_ERROR)),
        ];
    }

    public static function verify(Request $request): self
    {
        $upload = $request->validate([
            'payload' => ['required', 'string', 'max:8388608'],
            'signature' => ['required', 'string', 'max:512'],
            'photos' => ['sometimes', 'array', 'max:3'],
            'photos.*' => ['file', 'max:12288'],
        ]);
        $payload = json_decode($upload['payload'], true, 12);
        $data = Validator::make(is_array($payload) ? $payload : [], [
            'ticket' => ['required', 'string', 'max:4096'],
            'scan' => ['required', 'array'],
            'saved_at' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z'],
            'fields' => ['required', 'array'],
            'photos' => ['present', 'array', 'max:3'],
            'photos.*.sha256' => ['required', 'string', 'size:64'],
            'photos.*.name' => ['required', 'string', 'max:255'],
        ])->validate();

        try {
            $ticket = json_decode(Crypt::decryptString($data['ticket']), true);
        } catch (DecryptException) {
            abort(403, 'The checkpoint receipt could not be verified.');
        }

        $signature = base64_decode($upload['signature'], true);
        abort_unless(
            ($ticket['purpose'] ?? null) === 'patrol-sync-v1'
            && $ticket['scan'] === $data['scan']
            && $ticket['scan']['user_id'] === $request->user()->id
            && $ticket['scan']['guard_id'] === $request->user()->guardProfile->id
            && $signature !== false
            && openssl_verify($upload['payload'], $signature, $ticket['key'], OPENSSL_ALGO_SHA256) === 1,
            403, 'The signed patrol could not be verified for this guard.'
        );

        $photos = $request->file('photos', []);
        abort_unless(count($photos) === count($data['photos']), 422, 'Incident photo count differs from the signed record.');
        foreach ($photos as $index => $file) {
            $expected = $data['photos'][$index] ?? null;
            abort_unless(
                $expected && $file->getClientOriginalName() === $expected['name']
                && hash_equals($expected['sha256'], hash_file('sha256', $file->getRealPath())),
                422, 'An incident photo differs from the signed record.'
            );
        }

        // Rebuild only from verified fields. Outer request/query parameters cannot
        // override the signed checklist, coordinates, evidence IDs or scan ID.
        $fields = $data['fields'];
        unset($fields['incident_camera_images'], $fields['incident_image']);
        $fields['patrol_log_id'] = $ticket['scan']['id'];
        $form = Request::create('/', 'POST', $fields, [], ['incident_camera_images' => $photos]);
        $form->setUserResolver($request->getUserResolver());

        return new self(
            $form,
            hash('sha256', $upload['payload']),
            Carbon::parse($data['saved_at'])->timezone(config('app.timezone')),
            $ticket['scan'],
        );
    }

    public function assertMatches(User $user, PatrolLog $log): void
    {
        abort_unless($this->scan === self::identity($user, $log), 409, 'The original checkpoint scan has changed.');
    }

    private static function identity(User $user, PatrolLog $log): array
    {
        return [
            'user_id' => $user->id,
            'guard_id' => $user->guardProfile->id,
            'id' => $log->id,
            'checkpoint_id' => (int) $log->checkpoint_id,
            'checkpoint_code' => $log->checkpoint_code,
            'scanned_at' => $log->scanned_at->toIso8601String(),
        ];
    }
}
