<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\TestCase;

class SocialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'identity.secret' => base64_encode(random_bytes(48)), 'identity.dns' => false, 'services.google.client_id' => 'local-test', 'services.google.client_secret' => 'local-test', 'identity.secure_cookie' => false]);
    }

    private function provider(string $email, bool $verified = true)
    {
        $remote = SocialUser::fake(['id' => 'abc123', 'email' => $email, 'email_verified' => $verified]);
        $driver = \Mockery::mock();
        $driver->shouldReceive('enablePKCE', 'scopes')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($remote);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    public function test_verified_provider_creates_account_with_working_refresh_cookie(): void
    {
        $this->provider('new@example.org');
        $r = $this->get('/oauth/google/callback')->assertRedirect(config('identity.origin').'/account');
        $raw = $r->getCookie('sa_refresh', false)->getValue();
        $this->assertDatabaseHas('refresh_tokens', ['digest' => hash('sha256', $raw)]);
        $this->call('POST', '/api/v1/auth/refresh', [], ['sa_refresh' => $raw], [], ['HTTP_X_SECUREAUTH' => '1', 'HTTP_ACCEPT' => 'application/json'])->assertOk()->assertJsonPath('user.email', 'new@example.org');
        $this->assertFalse(User::firstOrFail()->has_password);
    }

    public function test_existing_email_does_not_merge(): void
    {
        User::factory()->create(['email' => 'existing@example.org']);
        $this->provider('existing@example.org');
        $this->get('/oauth/google/callback')->assertRedirect(config('identity.origin').'/login?social=failed');
        $this->assertDatabaseCount('social_accounts', 0);
        $this->assertDatabaseCount('user_sessions', 0);
    }

    public function test_provider_must_verify_the_email(): void
    {
        $this->provider('unverified@example.org', false);
        $this->get('/oauth/google/callback')->assertRedirect(config('identity.origin').'/login?social=failed');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_oauth_state_is_rejected_by_real_driver(): void
    {
        $this->get('/oauth/google/callback?code=local-test')->assertRedirect(config('identity.origin').'/login?social=failed');
        $this->assertDatabaseCount('users', 0);
    }
}
