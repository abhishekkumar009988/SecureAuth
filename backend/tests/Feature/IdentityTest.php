<?php

namespace Tests\Feature;

use App\Jobs\AccountMail;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IdentityTest extends TestCase
{
    use RefreshDatabase;

    private string $pass;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'identity.secret' => base64_encode(random_bytes(48)), 'identity.dns' => false, 'identity.breach_check' => false, 'identity.secure_cookie' => false, 'hashing.bcrypt.rounds' => 4]);
        $this->withHeaders(['X-SecureAuth' => '1', 'Origin' => config('identity.origin')]);
        Queue::fake();
        $this->pass = 'V7!'.bin2hex(random_bytes(12));
    }

    private function payload(array $over = []): array
    {
        return array_merge(['name' => 'Ryan Lake', 'email' => 'member@example.org', 'password' => $this->pass, 'password_confirmation' => $this->pass], $over);
    }

    private function user(string $email = 'member@example.org'): User
    {
        $u = User::factory()->create(['email' => $email, 'password' => Hash::make($this->pass), 'email_verified_at' => now()]);
        $u->assignRole(Role::findOrCreate('user', 'web'));

        return $u;
    }

    private function login(User $u, bool $remember = false)
    {
        return $this->postJson('/api/login', ['email' => $u->email, 'password' => $this->pass, 'remember' => $remember])->assertOk();
    }

    private function creds(User $u): array
    {
        $r = $this->login($u);

        return [$r->json('access_token'), $r->getCookie('sa_refresh', false)->getValue()];
    }

    private function mail(string $purpose): AccountMail
    {
        return Queue::pushed(AccountMail::class)->last(fn ($j) => $j->purpose === $purpose);
    }

    public function test_conventional_registration_accepts_three_fields_and_main_form_requires_confirmation(): void
    {
        $input = $this->payload();
        unset($input['password_confirmation']);
        $this->postJson('/api/v1/auth/register', $input)->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/register', $input)->assertCreated();
    }

    public function test_breached_password_is_rejected_without_sending_the_password(): void
    {
        config(['identity.breach_check' => true]);
        $sha = strtoupper(sha1($this->pass));
        $endpoint = 'https://api.pwnedpasswords.com/range/'.substr($sha, 0, 5);
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response(substr($sha, 5).':42')]);
        $this->postJson('/api/register', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('password');
        Http::assertSent(fn ($request) => $request->url() === $endpoint && $request->body() === '');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_verification_login_profile_and_logout(): void
    {
        $this->postJson('/api/register', $this->payload(['email' => ' MEMBER@example.org ']))->assertCreated()->assertJsonMissingPath('password');
        $u = User::firstOrFail();
        $this->assertSame('bcrypt', password_get_info($u->password)['algoName']);
        $this->assertTrue(Hash::check($this->pass, $u->password));
        $this->postJson('/api/login', ['email' => $u->email, 'password' => $this->pass])->assertForbidden();
        $job = $this->mail('verify');
        $this->postJson('/api/v1/auth/verify-otp', ['email' => $u->email, 'code' => $job->otp])->assertNoContent();
        $this->postJson('/api/v1/auth/verify-email', ['token' => $job->token])->assertUnprocessable();
        [$token] = $this->creds($u);
        $this->assertCount(3, explode('.', $token));
        $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonPath('data.email', $u->email)->assertJsonMissingPath('data.password');
        $this->postJson('/api/logout')->assertNoContent();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_invalid_registration_duplicate_and_password_rules(): void
    {
        $this->postJson('/api/register', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
        $this->postJson('/api/register', $this->payload(['email' => 'a@mailinator.com']))->assertJsonValidationErrors('email');
        $this->postJson('/api/register', $this->payload(['password' => 'abc', 'password_confirmation' => 'abc']))->assertJsonValidationErrors('password');
        $this->postJson('/api/register', $this->payload())->assertCreated();
        $this->postJson('/api/register', $this->payload())->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_queued_email_only_contains_verification_methods_that_still_work(): void
    {
        config(['mail.default' => 'array']);
        $inbox = Mail::mailer()->getSymfonyTransport();
        $this->postJson('/api/register', $this->payload())->assertCreated();
        $job = $this->mail('verify');
        $job->handle();
        $html = $inbox->messages()->last()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('<strong>'.$job->otp.'</strong>', $html);

        $this->travel(6)->minutes();
        $job->handle();
        $html = $inbox->messages()->last()->getOriginalMessage()->getHtmlBody();
        $this->assertStringNotContainsString('<strong>', $html);
        $this->assertStringContainsString('/verify-link#'.$job->token, $html);
        $this->travel(10)->minutes();
        $job->handle();
        $this->assertCount(2, $inbox->messages());

        $this->travelBack();
        [$token] = $this->creds($this->user('other@example.org'));
        $this->withToken($token)->postJson('/api/v1/profile/change-email', ['email' => 'changed@example.org', 'current_password' => $this->pass])->assertAccepted();
        $change = $this->mail('change_email');
        $change->handle();
        $html = $inbox->messages()->last()->getOriginalMessage()->getHtmlBody();
        $this->assertStringNotContainsString('<strong>', $html);
        $this->assertStringContainsString('/verify-link#'.$change->token, $html);
    }

    public function test_otp_attempts_expiry_and_link_single_use(): void
    {
        $this->postJson('/api/register', $this->payload())->assertCreated();
        $j = $this->mail('verify');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/verify-otp', ['email' => $j->email, 'code' => '000000'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/verify-otp', ['email' => $j->email, 'code' => $j->otp])->assertUnprocessable();
        $this->postJson('/api/v1/auth/verify-email', ['token' => $j->token])->assertNoContent();
        $this->postJson('/api/v1/auth/verify-email', ['token' => $j->token])->assertUnprocessable();
    }

    public function test_resend_supersedes_and_separate_expiries(): void
    {
        $this->postJson('/api/register', $this->payload())->assertCreated();
        $first = $this->mail('verify');
        $this->postJson('/api/v1/auth/resend-otp', ['email' => $first->email])->assertAccepted();
        Queue::assertPushed(AccountMail::class, 1);
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/resend-otp', ['email' => $first->email])->assertAccepted();
        $new = $this->mail('verify');
        $this->postJson('/api/v1/auth/verify-email', ['token' => $first->token])->assertUnprocessable();
        $this->travel(6)->minutes();
        $this->postJson('/api/v1/auth/verify-otp', ['email' => $new->email, 'code' => $new->otp])->assertUnprocessable();
        $this->travel(10)->minutes();
        $this->postJson('/api/v1/auth/verify-email', ['token' => $new->token])->assertUnprocessable();
    }

    public function test_signed_token_and_authoritative_expiry(): void
    {
        $u = $this->user();
        [$t] = $this->creds($u);
        $this->getJson('/api/user')->assertUnauthorized();
        $this->withToken('invalid')->getJson('/api/user')->assertUnauthorized();
        $this->withToken($t)->getJson('/api/user')->assertOk();
        JWT::$timestamp = time() + 1000;
        try {
            $this->getJson('/api/user')->assertUnauthorized();
        } finally {
            JWT::$timestamp = null;
        }
        $u->forceFill(['suspended' => true])->save();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_refresh_rotation_replay_and_cookie_flags(): void
    {
        $u = $this->user();
        $login = $this->login($u, true);
        $c = $login->getCookie('sa_refresh', false);
        $this->assertTrue($c->isHttpOnly());
        $this->assertGreaterThan(time(), $c->getExpiresTime());
        $this->assertSame('strict', $c->getSameSite());
        $refresh = fn ($raw) => $this->call('POST', '/api/v1/auth/refresh', [], ['sa_refresh' => $raw], [], ['HTTP_X_SECUREAUTH' => '1', 'HTTP_ACCEPT' => 'application/json']);
        $r = $refresh($c->getValue())->assertOk();
        $rotated = $r->getCookie('sa_refresh', false)->getValue();
        $this->assertNotSame($c->getValue(), $rotated);
        $refresh($c->getValue())->assertUnauthorized();
        $refresh($rotated)->assertUnauthorized();
        $this->withToken($r->json('access_token'))->getJson('/api/user')->assertUnauthorized();
    }

    public function test_reset_and_change_password_revoke_devices(): void
    {
        $u = $this->user();
        [$t] = $this->creds($u);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $u->email])->assertAccepted();
        $mail = $this->mail('reset');
        $new = 'R9!'.Str::random(24);
        $data = ['token' => $mail->token, 'password' => $new, 'password_confirmation' => $new];
        $this->postJson('/api/v1/auth/reset-password', $data)->assertNoContent();
        $this->postJson('/api/v1/auth/reset-password', $data)->assertUnprocessable();
        $this->withToken($t)->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => $u->email, 'password' => $this->pass])->assertUnauthorized();
        $this->pass = $new;
        [$t] = $this->creds($u);
        $another = 'Q7!'.Str::random(24);
        $this->withToken($t)->postJson('/api/v1/auth/change-password', ['current_password' => $new, 'password' => $another, 'password_confirmation' => $another])->assertNoContent();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_profile_session_isolation_and_admin_gate(): void
    {
        $a = $this->user();
        $b = $this->user('two@example.org');
        [$bt] = $this->creds($b);
        [$at] = $this->creds($a);
        $sid = DB::table('user_sessions')->where('user_id', $b->id)->value('id');
        $this->withToken($at)->deleteJson('/api/v1/sessions/'.$sid)->assertNotFound();
        $this->patchJson('/api/v1/profile', ['name' => 'New Name', 'version' => 1, 'id' => $b->id, 'role' => 'admin'])->assertOk();
        $this->patchJson('/api/v1/profile', ['name' => 'Old Name', 'version' => 1])->assertConflict();
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/sessions')->assertJsonMissing(['id' => $sid]);
        $this->getJson('/api/v1/activity')->assertJsonMissing(['user_id' => $b->id]);
        $this->postJson('/api/v1/auth/logout-all')->assertNoContent();
        $this->withToken($bt)->getJson('/api/user')->assertOk()->assertJsonPath('data.email', $b->email);
    }

    public function test_avatar_validation_and_ownership(): void
    {
        Storage::fake('local');
        $a = $this->user();
        $b = $this->user('b@example.org');
        [$at] = $this->creds($a);
        [$bt] = $this->creds($b);
        $this->withToken($at)->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->create('notes.txt', 5, 'text/plain')])->assertUnprocessable();
        $this->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('photo.jpg', 30, 30)])->assertOk();
        $this->get('/api/v1/profile/avatar')->assertOk();
        $this->withToken($bt)->get('/api/v1/profile/avatar')->assertNotFound();
        $this->withToken($at)->deleteJson('/api/v1/profile/avatar')->assertOk();
    }

    public function test_origin_throttle_and_validation(): void
    {
        $this->withHeader('Origin', 'https://example.invalid')->postJson('/api/login', [])->assertForbidden();
        $this->withHeader('Origin', config('identity.origin'));
        $u = $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => $u->email, 'password' => 'incorrect'])->assertUnauthorized();
        }
        $this->postJson('/api/login', ['email' => $u->email, 'password' => 'incorrect'])->assertTooManyRequests();
    }

    public function test_admin_suspend_revokes_access(): void
    {
        $a = $this->user();
        $a->assignRole(Role::findOrCreate('admin', 'web'));
        $b = $this->user('b@example.org');
        [$bt] = $this->creds($b);
        [$at] = $this->creds($a);
        $this->withToken($at)->patchJson('/api/v1/admin/users/'.$b->id.'/status', ['suspended' => true])->assertOk();
        $this->withToken($bt)->getJson('/api/user')->assertUnauthorized();
    }
}
