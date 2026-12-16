<?php

namespace Tests\Feature;

use App\Models\Checkpoint;
use App\Models\Guard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RfidApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_rfid_routes_require_a_valid_sanctum_token(): void
    {
        foreach (['api.rfid-scan', 'api.rfid-heartbeat', 'api.rfid-enrollment'] as $route) {
            $this->postJson(route($route))->assertUnauthorized();
            $this->postJson(route($route), [], ['Authorization' => 'Bearer invalid'])->assertUnauthorized();
            $this->getJson(route($route))->assertUnauthorized();
        }
    }

    public function test_a_browser_session_cannot_authenticate_a_reader(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('api.rfid-heartbeat'), ['device_uid' => 'ESP32-IT-01'])
            ->assertForbidden();
    }

    public function test_a_scan_token_cannot_submit_heartbeats_or_enroll_cards(): void
    {
        $headers = $this->rfidDeviceHeaders('ESP32-IT-01', ['device.scan']);
        $payload = ['device_uid' => 'ESP32-IT-01', 'rfid_uid' => 'F33C8D37'];

        $this->postJson(route('api.rfid-heartbeat'), $payload, $headers)->assertForbidden();
        $this->postJson(route('api.rfid-enrollment'), $payload, $headers)->assertForbidden();
        $this->assertDatabaseCount('rfid_enrollment_scans', 0);
    }

    public function test_checkpoint_codes_cannot_override_the_authenticated_device(): void
    {
        foreach (['IT', 'MPC'] as $location) {
            Checkpoint::create([
                'code' => "CP-{$location}-01",
                'name' => $location,
                'location' => $location,
                'device_uid' => "ESP32-{$location}-01",
                'status' => 'active',
            ]);
        }

        $headers = $this->rfidDeviceHeaders('ESP32-IT-01');
        $payload = ['device_uid' => 'ESP32-IT-01', 'rfid_uid' => 'F33C8D37'];
        foreach (['api.rfid-scan', 'api.rfid-heartbeat'] as $route) {
            foreach (['checkpoint_code', 'checkpoint', 'checkpoint_uid', 'code'] as $key) {
                $this->postJson(route($route), $payload + [$key => 'CP-MPC-01'], $headers)
                    ->assertForbidden();
            }
        }

        $this->assertDatabaseCount('patrol_logs', 0);
        $this->assertFalse(Checkpoint::whereNotNull('reader_last_seen_at')->exists());

        $this->postJson(route('api.rfid-heartbeat'), [
            'reader' => 'esp32-it-01',
            'checkpoint_code' => 'CP-IT-01',
        ], $headers)->assertOk()->assertJsonPath('checkpoint.device_uid', 'ESP32-IT-01');
    }

    public function test_device_token_is_bound_to_the_declared_device_uid(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $headers = $this->rfidDeviceHeaders('ESP32-IT-01', ['device.scan'], $user);

        $response = $this->postJson(route('api.rfid-scan'), [
            'rfid_uid' => 'F33C8D37',
            'device_uid' => 'ESP32-MPC-01',
        ], $headers);

        $response
            ->assertForbidden()
            ->assertJson([
                'message' => 'The API token does not belong to this RFID device.',
            ]);
    }

    public function test_valid_device_token_can_submit_a_scan(): void
    {
        $guardUser = User::factory()->create([
            'role' => 'guard',
            'must_change_password' => false,
        ]);

        Guard::create([
            'user_id' => $guardUser->id,
            'employee_no' => 'SG-001',
            'name' => 'Test Guard',
            'rfid_uid' => 'F33C8D37',
            'status' => 'active',
        ]);

        Checkpoint::create([
            'code' => 'CP-IT-01',
            'name' => 'IT Building',
            'location' => 'IT Building',
            'device_uid' => 'ESP32-IT-01',
            'status' => 'active',
        ]);

        $response = $this->postJson(route('api.rfid-scan'), [
            'rfid_uid' => 'F33C8D37',
            'device_uid' => 'ESP32-IT-01',
        ], $this->rfidDeviceHeaders('ESP32-IT-01', ['device.scan']));

        $response
            ->assertCreated()
            ->assertJsonPath('status', 'pending_selfie');
    }
}
