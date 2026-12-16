<?php

namespace Tests\Feature;

use App\Mail\IncidentReportSubmittedMail;
use App\Models\AuditLog;
use App\Models\Guard;
use App\Models\IncidentReport;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\IncidentAlertRouter;
use App\Services\SupervisorPushNotifier;
use App\Support\IncidentPriority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class IncidentRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_reports_use_the_same_rules_and_the_configured_recipient(): void
    {
        Mail::fake();
        config(['mail.supervisor_alert_to' => 'designated@example.com']);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'other@example.com']);
        $push = $this->mock(SupervisorPushNotifier::class);
        $push->shouldReceive('sendIncidentSubmitted')->once()->withArgs(fn ($report) => $report->severity === 'medium');
        $push->shouldReceive('sendIncidentSubmitted')->once()->withArgs(fn ($report) => $report->severity === 'critical');

        foreach (['Cleanliness / Sanitation Concern' => 'low', 'Property Damage / Vandalism' => 'medium', 'Fire Emergency' => 'critical'] as $category => $severity) {
            $this->actingAs($admin)->post(route('incidents.store'), [
                'category' => $category,
                'priority' => 'low',
                'location' => 'Library',
                'incident_at' => now()->subMinutes(2)->format('Y-m-d\TH:i'),
                'description' => 'Sample observation',
            ])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('incident_reports', ['category' => $category, 'severity' => $severity]);
        }

        Mail::assertSent(IncidentReportSubmittedMail::class, 1);
        Mail::assertSent(IncidentReportSubmittedMail::class, function (IncidentReportSubmittedMail $mail) {
            $mail->assertSeeInHtml('Security supervisor');
            $mail->assertSeeInHtml('Critical');
            $mail->assertSeeInHtml(route('incidents.index', ['report' => $mail->incidentReport->id]));

            return $mail->hasTo('designated@example.com') && ! $mail->hasTo('other@example.com')
                && $mail->incidentReport->category === 'Fire Emergency';
        });
        $this->getJson(route('incidents.critical'))->assertOk()->assertJsonPath('count', 1)
            ->assertJsonPath('incident.category', 'Fire Emergency');
        $this->assertSame(IncidentPriority::Critical, IncidentPriority::classify('Medical Emergency', 'low'));
        $this->assertSame(IncidentPriority::Critical, IncidentPriority::classify('Other', 'critical'));
    }

    public function test_push_failure_does_not_prevent_critical_email_delivery(): void
    {
        Mail::fake();
        config(['mail.supervisor_alert_to' => 'alerts@example.com']);
        $push = $this->mock(SupervisorPushNotifier::class);
        $push->shouldReceive('sendIncidentSubmitted')->once()->andThrow(new \RuntimeException('Simulated push failure'));
        $report = IncidentReport::create([
            'category' => 'Medical Emergency', 'priority' => 'critical', 'description' => 'Test report',
            'incident_at' => now(), 'reported_at' => now(), 'status' => 'submitted',
        ]);

        app(IncidentAlertRouter::class)->dispatch($report);

        Mail::assertSent(IncidentReportSubmittedMail::class, 1);
    }

    public function test_only_supervisors_can_monitor_and_acknowledge_pending_critical_reports(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'guard']);
        $guard = Guard::create([
            'user_id' => $user->id, 'employee_no' => 'ALERT-01', 'rfid_uid' => 'ALERT01',
            'name' => 'Test Guard', 'status' => 'active',
        ]);
        $create = fn ($priority, $status) => IncidentReport::create([
            'category' => 'Other', 'title' => 'Other', 'guard_id' => $guard->id, 'priority' => $priority,
            'description' => 'Private narrative', 'incident_at' => now(), 'reported_at' => now(), 'status' => $status,
        ]);
        $first = $create('critical', 'submitted');
        $latest = $create('high', 'submitted');
        $medium = $create('normal', 'submitted');
        $create('high', 'resolved');
        $create('critical', 'under_review');
        $url = route('incidents.critical');
        $acknowledge = route('incidents.acknowledge', $latest);

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($user)->getJson($url)->assertForbidden();
        $this->patchJson($acknowledge)->assertForbidden();
        $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonPath('count', 2)
            ->assertJsonPath('incident.id', $latest->id)->assertDontSee('Private narrative');
        $snapshot = $this->getJson($url.'?revision=previous')->assertOk()
            ->assertJsonPath('updates.incidents', 4)->assertJsonPath('updates.priorities', [0, 1, 4])
            ->assertDontSee('Private narrative')->json('updates.revision');
        $this->getJson($url.'?revision='.$snapshot)->assertJsonPath('updates', null);
        $this->get(route('dashboard'))->assertOk()->assertSee('Enable alarm')->assertSee('Acknowledge');
        $this->patchJson(route('incidents.acknowledge', $medium))->assertConflict();
        $this->patchJson($acknowledge)->assertOk();
        $this->patchJson($acknowledge)->assertOk();
        $this->assertSame('under_review', $latest->fresh()->status);
        $this->getJson($url.'?revision='.$snapshot)->assertJsonStructure(['updates' => ['recent', 'notifications']]);
        $this->assertSame(1, SystemNotification::where('user_id', $user->id)->where('badge', 'Under review')->count());
        $this->assertSame(1, AuditLog::where('action', 'incident_acknowledged')->count());
        $this->getJson($url)->assertJsonPath('count', 1)->assertJsonPath('incident.id', $first->id);
        $this->patchJson(route('incidents.acknowledge', $first))->assertOk();
        $this->getJson($url)->assertExactJson(['count' => 0, 'incident' => null]);
    }
}
