<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\IdentityPolicy;
use App\Services\Sessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Spatie\Permission\Models\Role;

class SocialController extends Controller
{
    public function providers()
    {
        return ['providers' => array_values(array_filter(['google', 'github'], fn ($p) => config("services.$p.client_id") && config("services.$p.client_secret")))];
    }

    public function accounts(Request $r)
    {
        return ['connected' => DB::table('social_accounts')->where('user_id', $r->user()->id)->pluck('provider'), 'available' => $this->providers()['providers']];
    }

    public function link(Request $r, string $provider)
    {
        abort_unless(in_array($provider, $this->providers()['providers'], true), 404);
        $v = $r->validate(['current_password' => 'required|string']);
        abort_unless($r->user()->has_password && Hash::check($v['current_password'], $r->user()->password), 422, 'Current password is incorrect.');
        $ticket = Str::random(64);
        Cache::put('link:'.hash('sha256', $ticket), [$r->user()->id, $r->attributes->get('device_session'), $provider], 120);

        return ['url' => '/oauth/'.$provider.'/redirect?ticket='.$ticket];
    }

    public function unlink(Request $r, string $provider)
    {
        $v = $r->validate(['current_password' => 'required|string']);
        abort_unless($r->user()->has_password && Hash::check($v['current_password'], $r->user()->password), 422, 'Verify your password to disconnect.');
        abort_unless(DB::table('social_accounts')->where(['provider' => $provider, 'user_id' => $r->user()->id])->delete(), 404);
        $r->user()->record('Disconnected '.$provider);

        return response()->noContent();
    }

    private function driver(string $provider)
    {
        abort_unless(in_array($provider, $this->providers()['providers'], true), 404);

        return Socialite::driver($provider)->enablePKCE()->scopes($provider === 'github' ? ['read:user', 'user:email'] : ['email', 'profile']);
    }

    public function redirect(Request $r, string $provider)
    {
        $driver = $this->driver($provider);
        $r->session()->regenerate();
        $r->session()->forget('link');
        if ($r->filled('ticket')) {
            $intent = Cache::pull('link:'.hash('sha256', (string) $r->query('ticket')));
            abort_unless($intent && $intent[2] === $provider, 403);
            $r->session()->put('link', $intent);
        }

        return $driver->redirect();
    }

    public function callback(Request $r, string $provider, IdentityPolicy $policy, Sessions $sessions)
    {
        $base = config('identity.origin');
        try {
            $identity = $this->driver($provider)->user();
            $intent = $r->session()->pull('link');
            $email = mb_strtolower((string) $identity->getEmail());
            if ($provider === 'github') {
                $emails = Http::withToken($identity->token)->acceptJson()->timeout(7)->get('https://api.github.com/user/emails')->throw()->json();
                $email = mb_strtolower((string) (collect($emails)->first(fn ($e) => $e['primary'] && $e['verified'])['email'] ?? ''));
            } else {
                abort_unless(($identity->user['verified_email'] ?? $identity->user['email_verified'] ?? false) === true, 403);
            }
            abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL) && $identity->getId(), 403);
            $policy->email($email);
            $user = DB::transaction(function () use ($intent, $provider, $identity, $email) {
                $key = ['provider' => $provider, 'subject' => (string) $identity->getId()];
                $linked = DB::table('social_accounts')->where($key)->first();
                if ($intent) {
                    $user = User::lockForUpdate()->findOrFail($intent[0]);
                    abort_unless(! $user->suspended && $user->email_verified_at && $intent[2] === $provider && DB::table('user_sessions')->where(['id' => $intent[1], 'user_id' => $user->id])->whereNull('revoked_at')->where('expires_at', '>', now())->exists(), 403);
                    abort_if($linked && $linked->user_id != $user->id, 409);
                } elseif ($linked) {
                    return User::findOrFail($linked->user_id);
                } else {
                    abort_if(User::whereEmail($email)->exists(), 409);
                    $user = User::create(['name' => mb_substr($identity->getName() ?: $identity->getNickname() ?: 'Member', 0, 100), 'email' => $email, 'password' => Hash::make(Str::random(60))]);
                    $user->forceFill(['has_password' => false, 'email_verified_at' => now()])->save();
                    $user->assignRole(Role::findOrCreate('user', 'web'));
                }
                if (! $linked) {
                    DB::table('social_accounts')->insert($key + ['user_id' => $user->id]);
                }
                $user->record('Connected '.$provider);

                return $user;
            }, 3);
            if ($intent) {
                return redirect()->away($base.'/account/connections');
            }
            $response = $sessions->start($user, $r, false);

            return redirect()->away($base.'/account')->withCookie($response->headers->getCookies()[0]);
        } catch (\Exception) {
            return redirect()->away($base.'/login?social=failed');
        } finally {
            $r->session()->invalidate();
        }
    }
}
