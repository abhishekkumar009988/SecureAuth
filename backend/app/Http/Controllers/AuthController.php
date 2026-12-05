<?php

namespace App\Http\Controllers;

use App\Http\Requests\IdentityRequest;
use App\Jobs\AccountMail;
use App\Models\User;
use App\Services\Challenges;
use App\Services\IdentityPolicy;
use App\Services\Sessions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class AuthController extends Controller
{
    public function __construct(private Challenges $challenges, private Sessions $sessions, private IdentityPolicy $policy) {}

    public function register(IdentityRequest $r)
    {
        $v = $r->validated();
        $this->policy->email($v['email']);
        $this->policy->password($v['password'], $v['email'], $v['name']);
        try {
            DB::transaction(function () use ($v) {
                $u = User::create(['name' => $v['name'], 'email' => $v['email'], 'password' => Hash::make($v['password'])]);
                $u->assignRole(Role::findOrCreate('user', 'web'));
                $u->record('Account created');
                $this->challenges->issue($u, 'verify');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email. Sign in or reset your password.']);
        }

        return response()->json(['message' => 'Check your email for a verification code.'], 201);
    }

    public function login(IdentityRequest $r)
    {
        $u = User::whereEmail($r->email)->first();
        $hash = $u?->password ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        $ok = Hash::check($r->password, $hash);
        if (! $ok || ! $u || ! $u->has_password) {
            $u?->record('Failed sign-in');
            abort(401, 'Email or password is incorrect.');
        }
        abort_if($u->suspended, 403, 'This account is suspended.');
        if (! $u->email_verified_at) {
            return response()->json(['message' => 'Verify your email first.', 'code' => 'verification_required'], 403);
        }

        return $this->sessions->start($u, $r, $r->boolean('remember'), $u->password);
    }

    private function verified(User $u, object $challenge): void
    {
        if ($challenge->purpose === 'change_email') {
            $previous = $u->email;
            $u->email = $challenge->email;
            $this->sessions->revoke($u);
            DB::table('verification_challenges')->where('user_id', $u->id)->delete();
            AccountMail::dispatch($previous, 'Your email address was changed');
        }
        $u->email_verified_at = now();
        $u->version++;
        $u->save();
        $u->record('Email verified');
    }

    public function verifyOtp(IdentityRequest $r)
    {
        $this->challenges->consume('verify', $this->verified(...), email: $r->email, code: $r->input('code'));

        return response()->noContent();
    }

    public function verifyLink(IdentityRequest $r)
    {
        try {
            $this->challenges->consume('email_link', $this->verified(...), token: $r->token);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This email is already in use.']);
        }

        return response()->noContent();
    }

    public function resend(IdentityRequest $r)
    {
        $u = User::whereEmail($r->email)->whereNull('email_verified_at')->first();
        if ($u && ! $u->suspended) {
            $this->challenges->issue($u, 'verify');
        }

        return response()->json(['message' => 'If verification is pending, check your inbox.'], 202);
    }

    public function forgot(IdentityRequest $r)
    {
        $u = User::whereEmail($r->email)->whereNotNull('email_verified_at')->first();
        if ($u && ! $u->suspended && $u->has_password) {
            $this->challenges->issue($u, 'reset');
        }

        return response()->json(['message' => 'If this account exists, a reset link will arrive by email.'], 202);
    }

    private function rotatePassword(User $u, string $password): void
    {
        $u->password = Hash::make($password);
        $u->version++;
        $u->save();
        $this->sessions->revoke($u);
        DB::table('verification_challenges')->where('user_id', $u->id)->delete();
        $u->record('Password changed');
        AccountMail::dispatch($u->email, 'Your password was changed');
    }

    public function reset(IdentityRequest $r)
    {
        $this->challenges->consume('reset', function (User $u) use ($r) {
            $this->policy->password($r->password, $u->email, $u->name);
            $this->rotatePassword($u, $r->password);
        }, token: $r->token);

        return response()->noContent();
    }

    public function changePassword(IdentityRequest $r)
    {
        $this->policy->password($r->password, $r->user()->email, $r->user()->name);
        DB::transaction(function () use ($r) {
            $u = User::lockForUpdate()->findOrFail($r->user()->id);
            abort_unless($u->has_password && Hash::check($r->current_password, $u->password), 422, 'Current password is incorrect.');
            $this->rotatePassword($u, $r->password);
        }, 3);

        return response()->noContent()->withCookie($this->sessions->cookie('', 1));
    }

    public function changeEmail(IdentityRequest $r)
    {
        $this->policy->email($r->email);
        DB::transaction(function () use ($r) {
            $u = User::lockForUpdate()->findOrFail($r->user()->id);
            abort_unless($u->has_password && Hash::check($r->current_password, $u->password), 422, 'Current password is incorrect.');
            abort_if(User::whereEmail($r->email)->exists(), 422, 'This email is already in use.');
            abort_unless($this->challenges->issue($u, 'change_email', $r->email), 429, 'Wait a minute before requesting another link.');
        }, 3);

        return response()->json(['message' => 'Confirm the link sent to your new address.'], 202);
    }

    public function refresh(Request $r)
    {
        return $this->sessions->refresh($r);
    }

    public function logout(Request $r)
    {
        return $this->end($r, false);
    }

    public function logoutAll(Request $r)
    {
        return $this->end($r, true);
    }

    private function end(Request $r, bool $all)
    {
        $this->sessions->revoke($r->user(), $all ? null : $r->attributes->get('device_session'));
        $r->user()->record($all ? 'Signed out all devices' : 'Signed out');

        return response()->noContent()->withCookie($this->sessions->cookie('', 1));
    }
}
