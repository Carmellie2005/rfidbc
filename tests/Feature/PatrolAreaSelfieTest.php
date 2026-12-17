<?php

namespace Tests\Feature;

use App\Mail\IncidentReportSubmittedMail;
use App\Models\Checkpoint;
use App\Models\Guard;
use App\Models\AuditLog;
use App\Models\IncidentReport;
use App\Models\PatrolLog;
use App\Models\User;
use App\Services\SupervisorPushNotifier;
use App\Support\ImageCompressor;
use App\Support\PatrolChecklist;
use App\Support\PatrolSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PatrolAreaSelfieTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_rfid_scan_creates_pending_selfie_patrol_without_face_registration(): void
    {
        [$user, $guard, $checkpoint] = $this->guardAndCheckpoint();

        $response = $this->postJson(route('api.rfid-scan'), [
            'rfid_uid' => 'F33C8D37',
            'device_uid' => 'ESP32-IT-01',
        ], $this->rfidDeviceHeaders('ESP32-IT-01', ['device.scan']));

        $response
            ->assertCreated()
            ->assertJson([
                'message' => 'RFID scan accepted. Take the required area selfie.',
                'status' => 'pending_selfie',
            ])
            ->assertJsonMissingPath('patrol_window')
            ->assertJsonMissingPath('testing_mode');

        $this->assertDatabaseHas('patrol_logs', [
            'guard_id' => $guard->id,
            'checkpoint_id' => $checkpoint->id,
            'rfid_uid' => 'F33C8D37',
            'checkpoint_code' => 'CP-IT-01',
            'rfid_status' => 'valid',
            'status' => 'pending_selfie',
        ]);
    }

    public function test_rfid_scan_requires_guard_to_change_temporary_password(): void
    {
        [$user, $guard, $checkpoint] = $this->guardAndCheckpoint();
        $user->update(['must_change_password' => true]);

        $response = $this->postJson(route('api.rfid-scan'), [
            'rfid_uid' => 'F33C8D37',
            'device_uid' => 'ESP32-IT-01',
        ], $this->rfidDeviceHeaders('ESP32-IT-01', ['device.scan']));

        $response
            ->assertStatus(423)
            ->assertJson([
                'message' => 'Change the temporary guard password before scanning checkpoints.',
                'status' => 'profile_incomplete',
            ]);

        $this->assertDatabaseHas('patrol_logs', [
            'guard_id' => $guard->id,
            'checkpoint_id' => $checkpoint->id,
            'rfid_uid' => 'F33C8D37',
            'checkpoint_code' => 'CP-IT-01',
            'rfid_status' => 'profile_incomplete',
            'status' => 'profile_incomplete',
        ]);
    }

    public function test_unregistered_rfid_scan_is_rejected_without_patrol_record(): void
    {
        [$user, $guard, $checkpoint] = $this->guardAndCheckpoint();

        $response = $this->postJson(route('api.rfid-scan'), [
            'rfid_uid' => 'UNREGISTERED123',
            'device_uid' => 'ESP32-IT-01',
        ], $this->rfidDeviceHeaders('ESP32-IT-01', ['device.scan']));

        $response
            ->assertUnprocessable()
            ->assertJson([
                'message' => 'RFID card is not registered to any guard. Scan rejected.',
                'status' => 'unregistered_rfid',
                'guard' => null,
            ]);

        $this->assertDatabaseCount('patrol_logs', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseMissing('guards', [
            'employee_no' => 'UNKNOWN',
            'rfid_uid' => 'UNKNOWN',
        ]);

        $checkpoint->refresh();

        $this->assertSame('unregistered_rfid', $checkpoint->reader_last_status);
        $this->assertSame('RFID card is not registered to any guard. Scan rejected.', $checkpoint->reader_last_message);
    }

    public function test_guard_can_complete_patrol_after_area_selfie_and_checklist(): void
    {
        Storage::fake('public');

        [$user, $guard, $patrolLog] = $this->pendingAreaSelfiePatrol();

        $response = $this
            ->actingAs($user)
            ->from(route('patrol.scan'))
            ->post(route('patrol.store'), [
                'patrol_log_id' => $patrolLog->id,
                ...$this->areaSelfiePayload(),
                ...$this->normalChecklistStatuses(),
            ]);

        $response
            ->assertRedirect(route('patrol.scan'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $patrolLog->refresh();

        $this->assertSame('valid', $patrolLog->status);
        $this->assertSame('image/jpeg', $patrolLog->area_selfie_mime_type);
        $this->assertNotNull($patrolLog->area_selfie_image_data);
        $this->assertEqualsWithDelta(10.3456789, (float) $patrolLog->area_selfie_latitude, 0.0000001);
        $this->assertEqualsWithDelta(124.1234567, (float) $patrolLog->area_selfie_longitude, 0.0000001);
        Storage::disk('public')->assertExists($patrolLog->area_selfie_path);

        $this->assertDatabaseHas('checklist_responses', [
            'patrol_log_id' => $patrolLog->id,
            'doors_checked' => 1,
            'gates_checked' => 1,
            'locks_checked' => 1,
            'lighting_ok' => 1,
            'visibility_checked' => 1,
            'cctv_alarm_checked' => 1,
        ]);
        $this->assertDatabaseCount('checklist_proof_photos', 0);
        $this->assertDatabaseHas('system_notifications', [
            'user_id' => $user->id,
            'type' => 'Patrol',
            'title' => 'Patrol submitted successfully',
            'body' => 'Your patrol at IT Building was recorded successfully.',
            'badge' => 'Patrol',
        ]);
    }

    public function test_guard_patrol_requires_area_selfie_before_submission(): void
    {
        [$user, $guard, $patrolLog] = $this->pendingAreaSelfiePatrol();

        $response = $this
            ->actingAs($user)
            ->from(route('patrol.scan'))
            ->post(route('patrol.store'), [
                'patrol_log_id' => $patrolLog->id,
                ...$this->normalChecklistStatuses(),
            ]);

        $response
            ->assertRedirect(route('patrol.scan'))
            ->assertSessionHasErrors('area_selfie_capture');

        $this->assertSame($guard->id, $patrolLog->guard_id);
        $this->assertDatabaseCount('checklist_responses', 0);
    }

    public function test_guard_can_cancel_pending_area_selfie_scan_without_saving_patrol_record(): void
    {
        [$user, $guard, $patrolLog] = $this->pendingAreaSelfiePatrol();

        $response = $this
            ->actingAs($user)
            ->postJson(route('patrol.cancel'), [
                'patrol_log_id' => $patrolLog->id,
            ]);

        $response
            ->assertOk()
            ->assertJson([
                'message' => 'Pending scan cancelled. Scan your RFID again when ready.',
            ]);

        $this->assertDatabaseMissing('patrol_logs', ['id' => $patrolLog->id]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'subject_type' => Guard::class,
            'subject_id' => $guard->id,
            'action' => 'patrol_scan_cancelled',
        ]);
        $this->assertSame(0, PatrolLog::whereKey($patrolLog->id)->count());
        $this->assertSame('cancelled', AuditLog::where('action', 'patrol_scan_cancelled')->first()?->properties['result']);
    }

    public function test_invalid_checklist_status_is_rejected(): void
    {
        Storage::fake('public');

        [$user, $guard, $patrolLog] = $this->pendingAreaSelfiePatrol();
        $checklistStatuses = $this->normalChecklistStatuses();
        $checklistStatuses['checklist_statuses']['lighting_ok'] = PatrolChecklist::STATUS_ISSUE;

        $response = $this
            ->actingAs($user)
            ->from(route('patrol.scan'))
            ->post(route('patrol.store'), [
                'patrol_log_id' => $patrolLog->id,
                ...$this->areaSelfiePayload(),
                ...$checklistStatuses,
            ]);

        $response
            ->assertRedirect(route('patrol.scan'))
            ->assertSessionHasErrors('checklist_statuses.lighting_ok');

        $this->assertSame($guard->id, $patrolLog->guard_id);
        $this->assertDatabaseCount('checklist_responses', 0);
        $this->assertDatabaseCount('checklist_proof_photos', 0);
    }

    public function test_patrol_scan_form_shows_area_selfie_step_instead_of_face_verification(): void
    {
        [$user] = $this->pendingAreaSelfiePatrol();

        $response = $this
            ->actingAs($user)
            ->get(route('patrol.scan'));

        $response
            ->assertOk()
            ->assertSee('Area Selfie')
            ->assertSee('Sync Now')
            ->assertSee('Save Offline')
            ->assertSee('patrol-sync.js')
            ->assertSee('Take Photo')
            ->assertSee('Take a photo at the checkpoint area')
            ->assertSee('GPS can be stamped on the saved photo')
            ->assertSee('Retake Photo')
            ->assertSee('Cancel Scan')
            ->assertSee('area_selfie_capture', false)
            ->assertSee('areaSelfieCameraOpen', false)
            ->assertSee('x-teleport="body"', false)
            ->assertSee('openAreaSelfieCamera()', false)
            ->assertSee('captureAreaSelfie()', false)
            ->assertSee('checklist_statuses[doors_checked]', false)
            ->assertSee('Walkways inspected')
            ->assertSee('Report any problem through an Incident Report.')
            ->assertDontSee('checklist_photos', false)
            ->assertDontSee('Checklist proof photo')
            ->assertDontSee('Scheduled patrol only')
            ->assertDontSee('Start Face Verification')
            ->assertDontSee('Face Verify')
            ->assertDontSee('face-verification-circle')
            ->assertDontSee('RFID UID')
            ->assertDontSee('F33C8D37');
    }

    public function test_guard_with_temporary_password_sees_password_prompt_before_scan_form(): void
    {
        [$user] = $this->pendingAreaSelfiePatrol();
        $user->update(['must_change_password' => true]);

        $response = $this
            ->actingAs($user)
            ->get(route('patrol.scan'));

        $response
            ->assertOk()
            ->assertSee('Welcome')
            ->assertSee('Hi, Cherry!')
            ->assertSee('Before you continue, set your own password for this guard account.')
            ->assertSee(route('password.temporary.update'), false)
            ->assertSee('Save Password')
            ->assertSee('aria-label="Show new password"', false)
            ->assertSee('aria-label="Show confirm password"', false)
            ->assertDontSee('temporary_password_current_password', false)
            ->assertDontSee('Listening for ESP32 scan')
            ->assertDontSee('Take Photo');
    }

    public function test_pending_scan_payload_reports_area_selfie_step(): void
    {
        [$user] = $this->pendingAreaSelfiePatrol();

        $response = $this
            ->actingAs($user)
            ->getJson(route('patrol.pending-scan'));

        $response
            ->assertOk()
            ->assertJsonPath('pending', true)
            ->assertJsonPath('patrol_log.status', 'pending_selfie')
            ->assertJsonPath('patrol_log.area_selfie_captured', false)
            ->assertJsonMissingPath('patrol_log.rfid_uid');
    }

    public function test_guard_can_view_saved_area_selfie_from_patrol_logs(): void
    {
        [$user, $guard, $patrolLog] = $this->pendingAreaSelfiePatrol();

        $patrolLog->update([
            'status' => 'valid',
            'area_selfie_mime_type' => 'image/jpeg',
            'area_selfie_image_data' => base64_encode('area-selfie-image'),
            'area_selfie_captured_at' => now(PatrolSchedule::TIMEZONE),
            'area_selfie_latitude' => 10.3456789,
            'area_selfie_longitude' => 124.1234567,
        ]);

        $this
            ->actingAs($user)
            ->get(route('patrol-logs.area-selfie.show', $patrolLog))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertContent('area-selfie-image');

        $this->assertSame($guard->id, $patrolLog->guard_id);
    }

    public function test_guard_can_submit_incident_with_area_selfie(): void
    {
        Storage::fake('public');

        [$user, $guard, $patrolLog] = $this->pendingAreaSelfiePatrol();

        $response = $this
            ->actingAs($user)
            ->from(route('patrol.scan'))
            ->post(route('patrol.store'), [
                'patrol_log_id' => $patrolLog->id,
                ...$this->areaSelfiePayload(),
                ...$this->normalChecklistStatuses(),
                'has_incident' => '1',
                'incident_category' => 'Property Damage / Vandalism',
                'incident_priority' => 'high',
                'incident_description' => 'Two people were seen near the restricted hallway.',
                'incident_camera_images' => [
                    UploadedFile::fake()->image('hallway-1.jpg'),
                    UploadedFile::fake()->image('hallway-2.jpg'),
                    UploadedFile::fake()->image('camera-photo.jpg'),
                ],
            ]);

        $response
            ->assertRedirect(route('patrol.scan'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $incident = IncidentReport::with('images')->first();

        $this->assertNotNull($incident);
        $this->assertSame($guard->id, $incident->guard_id);
        $this->assertSame('Property Damage / Vandalism', $incident->category);
        $this->assertCount(3, $incident->images);
        $this->assertSame(['camera', 'camera', 'camera'], $incident->images->pluck('source')->all());
        $this->assertSame($incident->images->first()->image_path, $incident->image_path);
        $incident->images->each(fn ($image) => Storage::disk('public')->assertExists($image->image_path));
        $this->assertDatabaseHas('system_notifications', [
            'user_id' => $user->id,
            'type' => 'Incident',
            'title' => 'Incident report submitted successfully',
            'body' => 'Your Property Damage / Vandalism incident report was submitted successfully.',
            'badge' => 'Incident',
        ]);
    }

    public function test_patrol_and_incident_images_are_compressed_before_storage(): void
    {
        Storage::fake('public');

        [$user, $guard, $patrolLog] = $this->pendingAreaSelfiePatrol();
        $response = $this
            ->actingAs($user)
            ->from(route('patrol.scan'))
            ->post(route('patrol.store'), [
                'patrol_log_id' => $patrolLog->id,
                ...$this->areaSelfiePayload(),
                ...$this->normalChecklistStatuses(),
                'has_incident' => '1',
                'incident_category' => 'Safety Hazard',
                'incident_priority' => 'normal',
                'incident_description' => 'Unknown person stayed near the checkpoint.',
                'incident_camera_images' => [
                    UploadedFile::fake()->image('incident-upload-1.png', 2400, 1800)->size(9000),
                    UploadedFile::fake()->image('incident-upload-2.jpg', 1800, 2400)->size(9000),
                ],
            ]);

        $response
            ->assertRedirect(route('patrol.scan'))
            ->assertSessionHasNoErrors();

        $patrolLog->refresh()->load('incidentReport.images');

        $this->assertSame($guard->id, $patrolLog->guard_id);
        $this->assertSame('image/jpeg', $patrolLog->area_selfie_mime_type);
        $this->assertStoredImageIsCompressedJpeg($patrolLog->area_selfie_path);

        $incidentImages = $patrolLog->incidentReport->images;
        $this->assertCount(2, $incidentImages);

        $incidentImages->each(function ($image) {
            $this->assertSame('image/jpeg', $image->mime_type);
            $this->assertStoredImageIsCompressedJpeg($image->image_path);
            $this->assertSame(base64_encode(Storage::disk('public')->get($image->image_path)), $image->image_data);
        });
    }

    public function test_offline_completion_preserves_the_new_scan_and_acknowledges_retries_once(): void
    {
        Storage::fake('public');
        [$user, $guard, $log] = $this->pendingAreaSelfiePatrol();
        $scannedAt = $log->scanned_at;
        $this->actingAs($user)->getJson(route('patrol.offline.session'))
            ->assertOk()->assertJsonPath('guard_id', $guard->id)->assertJsonStructure(['token', 'user_id']);
        $this->travel(4)->minutes();
        $packet = $this->signedPatrol($user, $log);
        $this->travel(5)->minutes();
        $this->app['auth']->forgetGuards();
        $next = $this->postJson(route('api.rfid-scan'), [
            'rfid_uid' => $guard->rfid_uid, 'device_uid' => 'ESP32-IT-01',
        ], $this->rfidDeviceHeaders('ESP32-IT-01'))->assertCreated()->json('patrol_log_id');
        $this->assertSame('expired', $log->fresh()->status);
        $this->actingAs($user)->postJson(route('patrol.offline.prepare'), [
            'patrol_log_id' => $log->id, 'public_key' => 'abcd',
        ])->assertConflict();

        foreach ([1, 2] as $attempt) {
            $this->postJson(route('patrol.offline.sync'), $packet + ['area_selfie_latitude' => '0'])
                ->assertOk()->assertExactJson([
                    'patrol_log_id' => $log->id,
                    'digest' => hash('sha256', $packet['payload']),
                ]);
        }
        $log->refresh();
        $this->assertSame('valid', $log->status);
        $this->assertTrue($log->scanned_at->equalTo($scannedAt));
        $this->assertTrue($log->device_saved_at->equalTo($scannedAt->copy()->addMinutes(4)));
        $this->assertTrue($log->synced_at->equalTo(now()));
        $this->assertSame('10.3456789', $log->area_selfie_latitude);
        $this->assertSame(1, $log->checklistResponse()->count());
        $this->assertSame(1, AuditLog::where('action', 'patrol_completed')->count());
        $this->assertSame('pending_selfie', PatrolLog::findOrFail($next)->status);
        $this->getJson(route('patrol.pending-scan'))->assertJsonPath('patrol_log.id', $next);
    }

    public function test_offline_signature_rejects_tampering_wrong_accounts_and_cancelled_scans(): void
    {
        [$user, $guard, $log] = $this->pendingAreaSelfiePatrol();
        $this->getJson(route('patrol.offline.session'))->assertUnauthorized();
        $packet = $this->signedPatrol($user, $log);
        $altered = str_replace('10.3456789', '12.0000000', $packet['payload']);
        $this->postJson(route('patrol.offline.sync'), ['payload' => $altered] + $packet)->assertForbidden();

        $other = User::factory()->create(['role' => 'guard']);
        $guard->replicate()->fill(['user_id' => $other->id, 'employee_no' => 'SG-002', 'rfid_uid' => 'ABCD2222'])->save();
        $this->actingAs($other)->postJson(route('patrol.offline.sync'), $packet)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->postJson(route('patrol.offline.sync'), $packet)->assertForbidden();
        $this->assertSame('pending_selfie', $log->fresh()->status);
        $this->actingAs($user)->postJson(route('patrol.cancel'), ['patrol_log_id' => $log->id])->assertOk();
        $this->postJson(route('patrol.offline.sync'), $packet)->assertUnprocessable();
        $this->assertDatabaseCount('checklist_responses', 0);
    }

    public function test_offline_incident_photos_are_verified_and_conflicting_submissions_are_rejected(): void
    {
        Storage::fake('public');
        Mail::fake();
        config(['mail.supervisor_alert_to' => 'alerts@example.com']);
        $push = $this->mock(SupervisorPushNotifier::class);
        $push->shouldReceive('sendIncidentSubmitted')->once();
        $push->shouldNotReceive('sendPatrolSubmitted');
        [$user, , $log] = $this->pendingAreaSelfiePatrol();
        $photos = [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')];
        $packet = $this->signedPatrol($user, $log, [
            'has_incident' => '1', 'incident_category' => 'Safety Hazard',
            'incident_priority' => 'high', 'incident_description' => 'Loose railing.',
            'incident_photo_captures' => [
                ['latitude' => 0, 'longitude' => 124.1, 'captured_at' => now()->toIso8601String()],
                ['latitude' => 10.5, 'longitude' => 0, 'captured_at' => now()->toIso8601String()],
            ],
        ], $photos);
        $second = $this->signedPatrol($user, $log);

        $this->post(route('patrol.offline.sync'), ['photos' => [UploadedFile::fake()->image('a.jpg', 20, 30), $photos[1]]] + $packet,
            ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post(route('patrol.offline.sync'), $packet, ['Accept' => 'application/json'])->assertOk();
        $this->post(route('patrol.offline.sync'), $packet, ['Accept' => 'application/json'])->assertOk();
        Mail::assertSent(IncidentReportSubmittedMail::class, 1);
        $this->postJson(route('patrol.offline.sync'), $second)->assertConflict();
        $this->assertSame(2, $log->fresh()->incidentReport->images()->count());
        $this->assertDatabaseHas('incident_report_images', ['original_name' => 'a.jpg', 'latitude' => 0, 'longitude' => 124.1]);
        $this->assertDatabaseHas('incident_report_images', ['original_name' => 'b.jpg', 'latitude' => 10.5, 'longitude' => 0]);
        $this->assertDatabaseCount('incident_reports', 1);
    }

    public function test_low_incident_is_in_app_only_and_only_escalations_trigger_notifications(): void
    {
        Storage::fake('public');
        Mail::fake();
        config(['mail.supervisor_alert_to' => 'alerts@example.com']);
        $supervisor = User::factory()->create(['role' => 'admin']);
        [$user, , $log] = $this->pendingAreaSelfiePatrol();
        $push = $this->mock(SupervisorPushNotifier::class);
        $push->shouldNotReceive('sendPatrolSubmitted');
        $push->shouldReceive('sendIncidentSubmitted')->once()->withArgs(fn ($incident) => $incident->severity === 'medium');
        $push->shouldReceive('sendIncidentSubmitted')->once()->withArgs(fn ($incident) => $incident->severity === 'critical');

        $this->actingAs($user)->post(route('patrol.store'), [
            'patrol_log_id' => $log->id,
            ...$this->areaSelfiePayload(),
            ...$this->normalChecklistStatuses(),
            'has_incident' => '1',
            'incident_category' => 'Lost and Found',
            'incident_description' => 'Found a bag.',
            'incident_camera_images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertSessionHasNoErrors();
        $incident = $log->incidentReport()->firstOrFail();
        $this->assertSame('low', $incident->severity);
        $this->assertTrue(\App\Support\NotificationFeed::unreadItemsFor($supervisor)->contains('title', 'Lost and Found'));
        Mail::assertNothingSent();

        $edit = route('guard.incidents.update', $incident);
        $this->patch($edit, ['category' => 'Facility Issue', 'priority' => 'low', 'description' => 'Damaged railing.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('medium', $incident->fresh()->severity);
        Mail::assertNothingSent();
        $this->patch($edit, ['category' => 'Safety Hazard', 'priority' => 'low', 'description' => 'Railing collapsed.'])
            ->assertSessionHasNoErrors();
        $this->patch($edit, ['category' => 'Other', 'priority' => 'low', 'description' => 'Updated account of the same incident.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('critical', $incident->fresh()->severity);
        Mail::assertSent(IncidentReportSubmittedMail::class, 1);
    }

    public function test_signed_patrol_still_requires_a_valid_selfie_gps_and_checklist(): void
    {
        [$user, , $log] = $this->pendingAreaSelfiePatrol();
        $packet = $this->signedPatrol($user, $log, ['area_selfie_latitude' => '100', 'checklist_statuses' => []]);
        $this->postJson(route('patrol.offline.sync'), $packet)
            ->assertUnprocessable()->assertJsonValidationErrors(['area_selfie_latitude', 'checklist_statuses']);
        $packet = $this->signedPatrol($user, $log, ['area_selfie_capture' => 'invalid']);
        $this->postJson(route('patrol.offline.sync'), $packet)
            ->assertUnprocessable()->assertJsonValidationErrors(['area_selfie_capture']);
        $this->assertSame('pending_selfie', $log->fresh()->status);
    }

    private function signedPatrol(User $user, PatrolLog $log, array $overrides = [], array $photos = []): array
    {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
        $config = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($config)) {
            $options['config'] = $config;
        }
        $key = openssl_pkey_new($options);
        $spki = preg_replace('/-----[^-]+-----|\s/', '', openssl_pkey_get_details($key)['key']);
        $receipt = $this->actingAs($user)->postJson(route('patrol.offline.prepare'), [
            'patrol_log_id' => $log->id, 'public_key' => $spki,
        ])->assertOk()->json();
        $payload = json_encode([
            ...$receipt,
            'saved_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'fields' => $overrides + $this->areaSelfiePayload() + $this->normalChecklistStatuses(),
            'photos' => array_map(fn ($file) => [
                'name' => $file->getClientOriginalName(), 'sha256' => hash_file('sha256', $file->getRealPath()),
            ], $photos),
        ], JSON_THROW_ON_ERROR);
        openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256);

        return ['payload' => $payload, 'signature' => base64_encode($signature), 'photos' => $photos];
    }

    private function areaSelfiePayload(): array
    {
        return [
            'area_selfie_capture' => $this->validImageDataUrl('area-selfie.jpg'),
            'area_selfie_captured_at' => now(PatrolSchedule::TIMEZONE)->toIso8601String(),
            'area_selfie_latitude' => '10.3456789',
            'area_selfie_longitude' => '124.1234567',
            'area_selfie_accuracy' => '8.25',
        ];
    }

    private function validImageDataUrl(string $name): string
    {
        $file = UploadedFile::fake()->image($name, 32, 32);

        return 'data:image/jpeg;base64,'.base64_encode(file_get_contents($file->getRealPath()));
    }

    private function normalChecklistStatuses(): array
    {
        return [
            'checklist_statuses' => array_fill_keys(array_keys(PatrolChecklist::items()), PatrolChecklist::STATUS_NORMAL),
        ];
    }

    private function assertStoredImageIsCompressedJpeg(string $path): void
    {
        Storage::disk('public')->assertExists($path);
        $this->assertStringEndsWith('.jpg', $path);

        $contents = Storage::disk('public')->get($path);
        $size = getimagesizefromstring($contents);

        $this->assertIsArray($size);
        $this->assertSame('image/jpeg', $size['mime']);
        $this->assertLessThanOrEqual(ImageCompressor::DEFAULT_MAX_DIMENSION, max($size[0], $size[1]));
    }

    private function pendingAreaSelfiePatrol(): array
    {
        [$user, $guard, $checkpoint] = $this->guardAndCheckpoint();

        $patrolLog = PatrolLog::create([
            'guard_id' => $guard->id,
            'checkpoint_id' => $checkpoint->id,
            'rfid_uid' => 'F33C8D37',
            'checkpoint_code' => 'CP-IT-01',
            'rfid_status' => 'valid',
            'status' => 'pending_selfie',
            'scanned_at' => now(PatrolSchedule::TIMEZONE),
        ]);

        return [$user, $guard, $patrolLog, $checkpoint];
    }

    private function guardAndCheckpoint(): array
    {
        $this->travelToPatrolWindow();

        $user = User::factory()->create([
            'name' => 'Cherry Ann Himo',
            'username' => 'cherry.ann',
            'role' => 'guard',
        ]);

        $guard = Guard::create([
            'user_id' => $user->id,
            'employee_no' => 'SG-001',
            'name' => 'Cherry Ann Himo',
            'rfid_uid' => 'F33C8D37',
            'shift' => 'Night Shift',
            'status' => 'active',
        ]);

        $checkpoint = Checkpoint::create([
            'code' => 'CP-IT-01',
            'name' => 'IT Building',
            'location' => 'IT Building',
            'device_uid' => 'ESP32-IT-01',
            'status' => 'active',
        ]);

        return [$user, $guard, $checkpoint];
    }

    private function travelToPatrolWindow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-26 17:00:00', PatrolSchedule::TIMEZONE));
    }
}
