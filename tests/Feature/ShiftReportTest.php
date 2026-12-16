<?php

namespace Tests\Feature;

use App\Models\Checkpoint;
use App\Models\Guard;
use App\Models\IncidentReport;
use App\Models\PatrolLog;
use App\Models\ShiftReport;
use App\Models\SosAlert;
use App\Models\SystemNotification;
use App\Models\User;
use App\Support\NotificationFeed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ShiftReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'duty_roster.rotation_start_hour' => 8,
            'duty_roster.timezone' => 'Asia/Manila',
            'duty_roster.rotation_start_date' => '2026-12-16',
            'duty_roster.rotation_start_guard' => 'SG-01',
            'duty_roster.rotation_guards' => ['SG-01', 'SG-02'],
            'duty_roster.fixed_evening_guards' => ['SG-03'],
        ]);
        $this->travelTo(Carbon::parse('2026-12-17 08:05:00', 'Asia/Manila'));
        Mail::fake();
    }

    private function generate(): ShiftReport
    {
        $this->artisan('reports:turnover')->assertSuccessful();

        return ShiftReport::sole();
    }

    public function test_runs_only_after_cutoff_and_preserves_shift_boundaries_and_privacy(): void
    {
        $supervisor = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'guard']);
        foreach (['Alex', 'Ben', 'Celia'] as $index => $name) {
            Guard::create(['name' => $name, 'employee_no' => 'SG-'.($index + 1), 'rfid_uid' => 'CARD-'.$index]);
        }
        $checkpoint = Checkpoint::create(['code' => 'CP1', 'name' => 'Library', 'location' => 'Main building']);
        Checkpoint::create(['code' => 'CP2', 'name' => 'Canteen', 'location' => 'Main building']);
        foreach ([
            '2026-12-16 07:59:59' => 'valid',
            '2026-12-16 08:00:00' => 'valid',
            '2026-12-16 09:00:00' => 'invalid',
            '2026-12-16 23:50:20' => 'suspicious',
            '2026-12-17 07:59:59' => 'pending_checklist',
            '2026-12-17 08:00:00' => 'valid',
        ] as $time => $status) {
            PatrolLog::create([
                'checkpoint_id' => $checkpoint->id, 'status' => $status, 'scanned_at' => $time,
                'rfid_uid' => 'PRIVATE-CARD', 'area_selfie_path' => 'PRIVATE-PHOTO',
            ]);
        }
        foreach (['07:59:59', '08:00:00'] as $time) {
            IncidentReport::create([
                'checkpoint_id' => $checkpoint->id, 'category' => 'Lighting', 'status' => 'submitted',
                'description' => 'PRIVATE-NOTES', 'incident_at' => '2026-12-15 18:00:00',
                'reported_at' => '2026-12-17 '.$time,
            ]);
            $alert = new SosAlert(['guard_name' => 'PRIVATE-NAME', 'employee_no' => 'SG-01', 'request_id' => $time]);
            $alert->created_at = '2026-12-17 '.$time;
            $alert->latitude = 10.1234567;
            $alert->save();
        }

        $this->travel(-1)->seconds();
        $this->artisan('reports:turnover')->assertSuccessful();
        $this->assertDatabaseCount('shift_reports', 0);
        $this->travel(1)->seconds();
        $this->assertTrue(app(Schedule::class)->dueEvents(app())->contains(
            fn ($event) => str_contains($event->command, 'reports:turnover')
        ));
        $report = $this->generate();
        $this->generate();
        $this->assertSame('2026-12-16', $report->duty_date);
        $this->assertNull($report->approved_at);
        $this->assertStringStartsWith('%PDF-', $report->pdf());
        $data = $report->snapshot;
        $this->assertSame('Alex', $data['outgoing']);
        $this->assertSame('Ben', $data['incoming']);
        $this->assertSame('Celia', $data['evening']);
        $this->assertSame(4, $data['total']);
        foreach (['incomplete', 'valid', 'suspicious', 'invalid', 'open_incidents', 'open_alerts'] as $key) {
            $this->assertSame(1, $data[$key]);
        }
        $this->assertSame(0, $data['checkpoints'][0]['total']);
        $this->assertSame('Dec 17, 7:59 AM', $data['checkpoints'][1]['last']);
        $this->assertSame('Library', $data['incidents'][0]['checkpoint']);
        $this->assertStringNotContainsString('PRIVATE-', json_encode($data));
        $this->assertStringNotContainsString('10.1234567', json_encode($data));
        $notification = SystemNotification::sole();
        $this->assertSame($supervisor->id, $notification->user_id);
        $this->assertSame(route('reports.turnover.show', $report, false), $notification->href);
        $this->assertTrue(NotificationFeed::unreadItemsFor($supervisor)->contains('href', $notification->href));
        $this->assertDatabaseHas('audit_logs', ['action' => 'shift_report_generated', 'subject_id' => $report->id]);
        Mail::assertNothingOutgoing();
    }

    public function test_a_restart_catches_up_with_no_duplicate_or_automatic_approval_even_for_quiet_shifts(): void
    {
        $first = $this->generate();
        $this->assertSame(0, $first->snapshot['total']);
        $this->travel(3)->days();
        $this->artisan('reports:turnover')->assertSuccessful();
        $this->artisan('reports:turnover')->assertSuccessful();
        $this->assertSame(['2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19'],
            ShiftReport::whereNull('approved_at')->orderBy('duty_date')->pluck('duty_date')->all());
        Mail::assertNothingOutgoing();
    }

    public function test_turnover_form_embeds_the_school_letterhead_and_footer(): void
    {
        $report = $this->generate();
        $html = view('system.reports.turnover.pdf', ['report' => $report, 'data' => $report->snapshot])->render();

        $this->assertStringContainsString('Bontoc Campus, San Ramon, Bontoc, Southern Leyte', $html);
        $this->assertStringContainsString('Leadership and Good Governance', $html);
        foreach (['slsu-letterhead.png', 'bagong-pilipinas.png', 'qs-rated-good.png', 'socotec-iso9001.jpg'] as $file) {
            $artwork = file_get_contents(public_path('images/pdf-template/'.$file));
            $this->assertTrue(str_contains($html, base64_encode($artwork)), "Missing school artwork: {$file}");
        }
    }

    public function test_turnover_remarks_are_followed_only_by_the_supervisor_name_position_and_office(): void
    {
        foreach (['Alex', 'Ben', 'Celia'] as $index => $name) {
            Guard::create(['name' => $name, 'employee_no' => 'SG-'.($index + 1), 'rfid_uid' => 'CARD-'.$index]);
        }
        $report = $this->generate();
        $render = fn () => $this->view('system.reports.turnover.pdf', [
            'report' => $report, 'data' => $report->snapshot,
        ]);
        $draft = $render();
        $draft->assertSeeInOrder([
            'Alex', 'Celia', 'Ben', 'Supervisor remarks', 'Awaiting supervisor approval', 'Ryan P. Tomol',
        ]);
        $afterRemarks = fn ($view) => str((string) $view)->after('<div class="remarks">')
            ->after('</div>')->stripTags()->squish()->toString();
        $this->assertSame('Ryan P. Tomol Supervisor Security and Safety Office', $afterRemarks($draft));

        $reviewer = User::factory()->create(['role' => 'admin', 'name' => 'Alice Reyes']);
        $this->actingAs($reviewer)->post(route('reports.turnover.approve', $report), [
            'revision' => $report->revision, 'remarks' => 'All entries checked.',
        ])->assertSessionHasNoErrors();
        $report->refresh();
        $approved = $render();
        $approved->assertSeeInOrder([
            'Alex', 'Celia', 'Ben', 'Reviewed and approved on', 'All entries checked.', 'Alice Reyes',
        ])->assertDontSee('Ryan P. Tomol')->assertDontSee('Awaiting supervisor approval');
        $this->assertSame('Alice Reyes Supervisor Security and Safety Office', $afterRemarks($approved));
    }

    public function test_supervisor_can_review_save_approve_and_download_a_frozen_copy(): void
    {
        $reviewer = User::factory()->create(['role' => 'admin', 'name' => 'Alice Reyes']);
        $report = $this->generate();
        $show = route('reports.turnover.show', $report);
        $pdf = route('reports.turnover.pdf', $report);
        $remarks = route('reports.turnover.remarks', $report);
        $approve = route('reports.turnover.approve', $report);
        $this->actingAs($reviewer)->get(route('reports.index'))->assertOk()->assertSee('Shift Turnover Reports');
        $this->get(route('reports.turnover.index'))->assertOk()->assertSee('Pending review')->assertSee($report->reference());
        $this->get($show)->assertOk()->assertSee('Approve & Archive');
        $this->get($pdf.'?preview=1')->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="STR-2026-12-16-draft.pdf"');
        $draft = $report->pdf();
        PatrolLog::create(['status' => 'valid', 'rfid_uid' => 'test', 'scanned_at' => '2026-12-16 16:00:00']);
        $this->post($remarks, ['revision' => 1, 'remarks' => 'Check the lights.'])
            ->assertRedirect($show)->assertSessionHas('status');
        $report->refresh();
        $this->assertNotSame($draft, $report->pdf());
        $this->assertNull($report->approved_at);
        $this->assertSame('Check the lights.', $report->remarks);
        $this->post($approve, ['revision' => 1, 'remarks' => 'stale'])->assertSessionHasErrors('revision');
        $this->assertNull($report->refresh()->approved_at);
        $this->post($approve, [
            'revision' => 2, 'remarks' => 'Reviewed the lighting issue.', 'approved_by' => 999,
            'snapshot' => ['total' => 99], 'approved_at' => '2001-01-01',
        ])->assertRedirect($show);
        $report->refresh();
        $this->assertSame(0, $report->snapshot['total']);
        $this->assertSame('Reviewed the lighting issue.', $report->remarks);
        $this->assertSame($reviewer->id, $report->approved_by);
        $this->assertTrue($report->approved_at->eq(now()));
        $approved = $report->pdf();
        $this->get($show)->assertOk()->assertSee('Alice Reyes')->assertSee('Reviewed the lighting issue.')->assertDontSee('Approve & Archive');
        $this->get($pdf)->assertOk()->assertDownload('STR-2026-12-16-approved.pdf')->assertContent($approved);
        $this->get(route('reports.turnover.index', ['status' => 'pending']))->assertDontSee($report->reference());
        $this->get(route('reports.turnover.index', ['date' => '2026-12-16', 'status' => 'archived']))->assertSee($report->reference());
        foreach ([$approve, $remarks] as $url) {
            $this->post($url, ['revision' => 3, 'remarks' => 'overwrite'])->assertSessionHasErrors('revision');
        }
        $this->assertSame($approved, $report->refresh()->pdf());
        $this->assertSame(1, PatrolLog::count());
        foreach (['shift_report_approved', 'shift_report_remarks_saved', 'shift_report_downloaded'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'user_id' => $reviewer->id, 'subject_id' => $report->id]);
        }
        Mail::assertNothingOutgoing();
    }

    public function test_guards_and_visitors_cannot_view_or_modify_reports(): void
    {
        $guard = User::factory()->create(['role' => 'guard']);
        Guard::create(['user_id' => $guard->id, 'employee_no' => 'SG-01', 'rfid_uid' => 'test', 'name' => 'Guard']);
        $report = $this->generate();
        $this->get(route('reports.turnover.pdf', $report))->assertRedirect(route('login'));
        $this->actingAs($guard);
        $this->get(route('reports.turnover.index'))->assertForbidden();
        $this->get(route('reports.turnover.show', $report))->assertForbidden();
        $this->get(route('reports.turnover.pdf', $report))->assertForbidden();
        foreach (['approve', 'remarks'] as $action) {
            $this->post(route('reports.turnover.'.$action, $report), ['revision' => 1, 'remarks' => 'changed'])->assertForbidden();
        }
        $this->assertNull($report->refresh()->approved_at);
        $this->assertNull($report->remarks);
    }
}
