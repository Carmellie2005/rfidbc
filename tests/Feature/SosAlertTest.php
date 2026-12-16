<?php

namespace Tests\Feature;

use App\Jobs\SendSosPush;
use App\Models\Guard;
use App\Models\SosAlert;
use App\Models\User;
use App\Services\SupervisorPushNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class SosAlertTest extends TestCase
{
    use RefreshDatabase;

    private function guard(): User
    {
        $user = User::factory()->create(['role' => 'guard', 'must_change_password' => false]);
        Guard::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'employee_no' => 'SG-'.$user->id,
            'rfid_uid' => 'TEST-'.$user->id,
            'status' => 'active',
        ]);

        return $user;
    }

    private function send(User $guard): SosAlert
    {
        Bus::fake();
        $this->actingAs($guard)->postJson(route('sos.store'), [
            'request_id' => str_repeat('a', 32),
            'guard_id' => 999,
            'resolved_at' => now(),
        ])->assertCreated()->assertJsonPath('alert.status', 'pending')->assertJsonPath('alert.located', false);

        return SosAlert::sole();
    }

    public function test_guard_does_not_need_a_patrol_or_location_and_retries_do_not_duplicate_notifications(): void
    {
        $admins = User::factory()->count(2)->create(['role' => 'admin']);
        $guard = $this->guard();
        $alert = $this->send($guard);
        $this->assertSame($guard->guardProfile->id, $alert->guard_id);
        $this->assertDatabaseCount('patrol_logs', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sos_sent', 'user_id' => $guard->id]);

        foreach ([$alert->request_id, str_repeat('b', 32)] as $id) {
            $this->postJson(route('sos.store'), ['request_id' => $id])
                ->assertOk()->assertJsonPath('alert.id', $alert->id);
        }
        $this->assertDatabaseCount('sos_alerts', 1);
        $this->assertDatabaseCount('system_notifications', 2);
        foreach ($admins as $admin) {
            $this->assertDatabaseHas('system_notifications', ['user_id' => $admin->id, 'type' => 'SOS']);
        }
        Bus::assertDispatchedAfterResponse(SendSosPush::class, 1);
        $notifier = $this->mock(SupervisorPushNotifier::class);
        $notifier->shouldReceive('sendSosAlert')->once()->withArgs(fn (SosAlert $item) => $item->is($alert));
        (new SendSosPush($alert->id))->handle($notifier);
    }

    public function test_guard_can_share_gps_and_category_independently_and_supervisor_sees_both(): void
    {
        $alert = $this->send($this->guard());
        $details = route('sos.details', $alert);
        $this->postJson($details, [])->assertUnprocessable();
        $this->postJson($details, ['category' => 'Unknown'])->assertUnprocessable();
        $this->postJson($details, ['latitude' => 10])->assertUnprocessable();
        $this->postJson($details, ['latitude' => 95, 'longitude' => 124])->assertUnprocessable();
        $this->postJson($details, ['latitude' => 10.34, 'longitude' => 124.85, 'accuracy_m' => 7.3])
            ->assertOk()->assertJsonPath('alert.located', true);
        $this->postJson($details, ['category' => 'Fire'])->assertOk()->assertJsonPath('alert.category', 'Fire');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->getJson(route('sos.active'))->assertOk()
            ->assertJsonPath('alerts.0.latitude', 10.34)->assertJsonPath('alerts.0.longitude', 124.85)
            ->assertJsonPath('alerts.0.accuracy', 8)->assertJsonPath('alerts.0.category', 'Fire');
        $this->getJson(route('sos.active', ['summary' => 1]))->assertExactJson(['count' => 1]);
        $this->get(route('sos.index'))->assertOk()->assertSee('Acknowledge SOS')->assertDontSee('guardSos(');
    }

    public function test_only_supervisors_can_acknowledge_and_resolve_in_order_and_original_responder_is_preserved(): void
    {
        $guard = $this->guard();
        $admin = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'admin']);
        $alert = $this->send($guard);
        $ack = route('sos.acknowledge', $alert);
        $resolve = route('sos.resolve', $alert);
        $this->postJson($ack)->assertForbidden();
        $this->postJson($resolve)->assertForbidden();
        $this->actingAs($admin)->post($resolve)->assertRedirect(route('sos.index'));
        $this->assertNull($alert->refresh()->resolved_at);
        $this->post($ack)->assertRedirect(route('sos.index'));
        $this->actingAs($other)->post($ack);
        $this->assertSame($admin->id, $alert->refresh()->acknowledged_by);
        $this->actingAs($guard)->getJson(route('sos.status'))->assertJsonPath('alert.status', 'acknowledged');
        $this->actingAs($other)->post($resolve)->assertRedirect(route('sos.index'));
        $this->assertSame($other->id, $alert->refresh()->resolved_by);
        $this->getJson(route('sos.active'))->assertExactJson(['alerts' => []]);
        $this->get(route('sos.index'))->assertOk()->assertSee($alert->guard_name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sos_acknowledged', 'user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sos_resolved', 'user_id' => $other->id]);
        $this->actingAs($guard)->getJson(route('sos.status', ['request_id' => $alert->request_id]))
            ->assertJsonPath('alert.status', 'resolved');
        $this->postJson(route('sos.details', $alert), ['category' => 'Other'])->assertConflict();
        $this->postJson(route('sos.store'), ['request_id' => $alert->request_id])->assertOk()->assertJsonPath('alert.status', 'resolved');
        $this->postJson(route('sos.store'), ['request_id' => str_repeat('c', 32)])->assertCreated();
    }

    public function test_sos_is_private_to_the_reporting_guard_and_supervisors(): void
    {
        $this->postJson(route('sos.store'))->assertUnauthorized();
        $this->getJson(route('sos.active'))->assertUnauthorized();
        $guard = $this->guard();
        $alert = $this->send($guard);
        $other = $this->guard();
        $this->actingAs($other)->getJson(route('sos.status', ['request_id' => $alert->request_id]))->assertJsonPath('alert', null);
        $this->getJson(route('sos.index'))->assertForbidden();
        $this->getJson(route('sos.active'))->assertForbidden();
        $this->postJson(route('sos.details', $alert), ['category' => 'Fire'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->postJson(route('sos.store'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'guard']))->postJson(route('sos.store'))->assertForbidden();
        $other->guardProfile->update(['status' => 'inactive']);
        $this->actingAs($other)->postJson(route('sos.store'))->assertForbidden();
    }

    public function test_guards_have_a_global_hold_button_and_optional_phone_fallback(): void
    {
        $this->actingAs($this->guard())->get(route('guard.quick-help'))
            ->assertOk()->assertSee('guardSos(')->assertSee('Hold 2 seconds to send SOS')->assertDontSee('href="tel:', false);
        config(['services.campus_security_phone' => '+63 000 000 0000']);
        $this->get(route('patrol.scan'))->assertOk()->assertSee('href="tel:+630000000000"', false);
    }
}
