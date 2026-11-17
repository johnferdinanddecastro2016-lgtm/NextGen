<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\IntegrationReadiness;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BusinessOperationsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_login_and_authenticated_pages_are_not_cacheable_and_have_security_headers(): void
    {
        $this->get(route('login'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Cache-Control', 'no-store, private');
        $response = $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('my-booking'))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_public_reservation_details_are_not_cacheable(): void
    {
        $this->get(route('customer.reservation'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_queue_heartbeat_is_observed_and_expires_instead_of_assuming_a_worker_is_running(): void
    {
        $this->freezeTime();
        $readiness = app(IntegrationReadiness::class);
        config(['queue.default' => 'database']);
        $this->assertFalse(collect($readiness->productionChecks())->keyBy('name')['Queue worker observed']['ready']);

        Event::dispatch(new Looping('database', 'default'));

        $this->assertTrue(collect($readiness->productionChecks())->keyBy('name')['Queue worker observed']['ready']);
        $this->travel(4)->minutes();
        $this->assertFalse(collect($readiness->productionChecks())->keyBy('name')['Queue worker observed']['ready']);
    }

    public function test_missing_production_configuration_returns_a_failing_exit_code(): void
    {
        config(['app.debug' => true, 'app.url' => 'http://localhost', 'session.secure' => false]);
        User::factory()->create(['role' => 'owner', 'password' => Hash::make('password123')]);

        $this->artisan('resort:check-production')->expectsOutputToContain('Production blockers remain')->assertFailed();
    }

    public function test_default_staff_password_is_a_production_blocker(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'password' => Hash::make('password123')]);
        $readiness = app(IntegrationReadiness::class);

        $this->assertFalse(collect($readiness->productionChecks())->keyBy('name')['Owner access']['ready']);
        $owner->update(['password' => 'changed-owner-password123']);

        $this->assertTrue(collect($readiness->productionChecks())->keyBy('name')['Owner access']['ready']);
    }

    public function test_production_https_response_enables_hsts(): void
    {
        $this->app->instance('env', 'production');

        $this->get('https://localhost/login')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_known_default_password_cannot_sign_in_on_a_production_server(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'password' => 'password123']);
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app->instance('env', 'production');

        $this->from(route('login'))->post(route('login.submit'), ['login' => $owner->email, 'password' => 'password123'])->assertSessionHasErrors('login');

        $this->assertGuest();
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_stale_backup_and_restore_drill_are_visible_in_owner_settings(): void
    {
        $this->freezeTime();
        Cache::put('operations:last_backup', now()->subDays(2)->timestamp);
        Cache::put('operations:last_restore_test', now()->subDays(31)->timestamp);
        $owner = User::factory()->create(['role' => 'owner']);

        $response = $this->actingAs($owner)->get(route('settings.resort'))->assertOk()->assertSee('Business operations checks')->assertSee('Action required');

        $response->assertViewHas('productionChecks', fn (array $checks): bool => ! collect($checks)->keyBy('name')['Verified backup']['ready'] && ! collect($checks)->keyBy('name')['Restore drill']['ready']);
    }

    public function test_a_missing_backup_is_not_reported_as_ready_even_with_a_recent_success_timestamp(): void
    {
        Cache::put('operations:last_backup', now()->timestamp);
        Cache::put('operations:last_backup_path', storage_path('app/backups/missing-archive.zip'));

        $checks = collect(app(IntegrationReadiness::class)->productionChecks())->keyBy('name');

        $this->assertFalse($checks['Verified backup']['ready']);
    }
}
