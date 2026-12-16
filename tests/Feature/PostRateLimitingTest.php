<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PostRateLimitingTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_application_post_route_has_a_throttle(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (! in_array('POST', $route->methods(), true)) {
                continue;
            }

            $groups = $route->middleware();
            if (in_array('api', $groups, true) || in_array('web', $groups, true)) {
                $limiter = in_array('api', $groups, true) ? 'api' : 'web-post';
                $this->assertContains(
                    ThrottleRequests::class.':'.$limiter,
                    Route::gatherRouteMiddleware($route),
                    $route->uri()
                );
            }
        }
    }

    public function test_missing_or_invalid_tokens_are_throttled_before_authentication(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 180; $i++) {
            $headers = $i % 2 ? ['Authorization' => 'Bearer invalid'] : [];
            $this->postJson(route('api.rfid-scan'), [], $headers)->assertUnauthorized();
        }

        $this->postJson(route('api.rfid-enrollment'), [], ['X-Forwarded-For' => '192.0.2.10'])
            ->assertTooManyRequests()->assertHeader('Retry-After');

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
            ->postJson(route('api.rfid-scan'))->assertUnauthorized();
    }

    public function test_readers_owned_by_one_supervisor_have_separate_limits(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create(['role' => 'admin']);
        $first = $this->rfidEnrollmentHeaders('REG-1', $owner);
        $second = $this->rfidEnrollmentHeaders('REG-2', $owner);
        $url = route('api.rfid-enrollment');
        $payload = ['device_uid' => 'REG-1', 'rfid_uid' => 'F33C8D37'];

        for ($i = 0; $i < 60; $i++) {
            $this->postJson($url, $payload, $first)->assertCreated();
        }

        $this->postJson($url, $payload, $first)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->getJson($url.'?'.http_build_query($payload), $first)->assertTooManyRequests();
        $this->assertDatabaseCount('rfid_enrollment_scans', 60);

        Auth::forgetGuards();
        $payload['device_uid'] = 'REG-2';
        $this->postJson($url, $payload, $second)->assertCreated();
    }

    public function test_web_post_limits_are_separate_by_user_and_route_and_expire(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $this->actingAs($user);
        $url = route('presence.heartbeat');

        for ($i = 0; $i < 30; $i++) {
            $this->postJson($url)->assertNoContent();
        }

        $this->postJson($url)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->postJson('/confirm-password')->assertUnprocessable()->assertHeader('X-RateLimit-Limit', 6);
        $this->actingAs(User::factory()->create())->postJson($url)->assertNoContent();

        $this->travel(61)->seconds();
        $this->actingAs($user)->postJson($url)->assertNoContent();
    }

    public function test_login_requests_are_limited_by_ip_even_before_validation(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/login', ['email' => "user{$i}"])->assertUnprocessable();
        }

        $this->postJson('/login')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->get('/login')->assertOk();
    }
}
