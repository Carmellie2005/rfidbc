<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class GuardQuickHelpTest extends TestCase
{
    use RefreshDatabase;

    public function test_guard_can_view_quick_help_in_three_languages(): void
    {
        $guard = User::factory()->create(['role' => 'guard']);

        $this->actingAs($guard)
            ->get(route('guard.quick-help'))
            ->assertOk()
            ->assertSee('Tutorial & Help')
            ->assertSee('Replay Tutorial')
            ->assertSee('English')
            ->assertSee('Tagalog')
            ->assertSee('Bisaya')
            ->assertSee('Take and Save Evidence Photo')
            ->assertSee('Kung malapit sa checkpoint')
            ->assertSee('Simulan ang patrol')
            ->assertSee('Pagsugod sa patrol');
    }

    public function test_every_tutorial_topic_has_a_screenshot_and_all_three_translations(): void
    {
        $topics = ['start', 'rfid', 'selfie', 'checklist', 'incident', 'sos', 'offline', 'trouble'];
        $page = $this->actingAs(User::factory()->create(['role' => 'guard']))
            ->get(route('guard.quick-help'))->assertOk();

        foreach ($topics as $topic) {
            $image = 'images/guard-guide/'.$topic.'.png';
            $this->assertFileExists(public_path($image));
            $page->assertSee($image);
        }

        foreach (['en', 'tl', 'ceb'] as $locale) {
            $guide = Lang::get('guard_tutorial', [], $locale, false);
            $this->assertSame($topics, array_keys($guide['lessons']));
            foreach ($guide['lessons'] as $lesson) {
                $page->assertSee($lesson['title']);
                $this->assertNotEmpty($lesson['alt']);
                $this->assertNotEmpty($lesson['instructions']);
            }
        }
    }

    public function test_supervisor_cannot_open_guard_quick_help(): void
    {
        $supervisor = User::factory()->create(['role' => 'admin']);

        $this->actingAs($supervisor)
            ->get(route('guard.quick-help'))
            ->assertForbidden();
    }
}
