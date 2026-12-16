<?php

namespace Tests\Feature;

use App\Models\Guard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuardTutorialTest extends TestCase
{
    use RefreshDatabase;

    public function test_guide_opens_after_password_change_and_stays_available_for_replay_after_completion(): void
    {
        $user = User::factory()->create([
            'role' => 'guard',
            'must_change_password' => true,
            'guard_tutorial_completed_at' => null,
        ]);
        Guard::create([
            'user_id' => $user->id,
            'name' => 'Demo Guard',
            'employee_no' => 'SG-001',
            'rfid_uid' => 'ABC12345',
            'shift' => 'Night Shift',
            'status' => 'active',
        ]);

        $this->actingAs($user)->get(route('patrol.scan'))->assertOk()->assertDontSee('guardTutorial(');
        $this->put(route('password.temporary.update'), [
            'password' => 'new-guard-password',
            'password_confirmation' => 'new-guard-password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('patrol.scan'));

        $this->get(route('patrol.scan'))
            ->assertOk()->assertSee('guardTutorial(')->assertSee('images/guard-guide/start.png');
        $this->postJson(route('guard.tutorial.complete'))->assertOk();
        $completedAt = $user->refresh()->guard_tutorial_completed_at;

        $this->travel(1)->minute();
        $this->get(route('patrol.scan'))->assertOk()->assertDontSee('guardTutorial(')->assertSee('Tutorial & Help');
        $this->get(route('guard.quick-help'))->assertOk()->assertSee('guardTutorial(')->assertSee('Replay Tutorial');
        $this->assertTrue($user->refresh()->guard_tutorial_completed_at->equalTo($completedAt));
    }

    public function test_guard_can_complete_tutorial(): void
    {
        $guard = User::factory()->create([
            'role' => 'guard',
            'guard_tutorial_completed_at' => null,
        ]);

        $this
            ->actingAs($guard)
            ->postJson(route('guard.tutorial.complete'))
            ->assertOk()
            ->assertJson([
                'completed' => true,
            ]);

        $this->assertNotNull($guard->refresh()->guard_tutorial_completed_at);
    }

    public function test_supervisor_cannot_complete_guard_tutorial(): void
    {
        $supervisor = User::factory()->create([
            'role' => 'admin',
        ]);

        $this
            ->actingAs($supervisor)
            ->postJson(route('guard.tutorial.complete'))
            ->assertForbidden();
    }
}
