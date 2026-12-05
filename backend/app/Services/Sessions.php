<?php

namespace App\Services;

use App\Http\Resources\Profile;
use App\Jobs\AccountMail;
use App\Models\User;
use Carbon\Carbon;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class Sessions
{
    const COOKIE = 'sa_refresh';

    private function key(): string
    {
        $key = base64_decode((string) config('identity.secret'), true);
        abort_unless($key !== false && strlen($key) >= 32, 503, 'Sign-in configuration is unavailable.');

        return $key;
    }

    public function start(User $user, Request $request, bool $remember, ?string $checkedHash = null)
    {
        return DB::transaction(function () use ($user, $request, $remember, $checkedHash) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            abort_if($user->suspended || ! $user->email_verified_at, 403, 'Account unavailable.');
            abort_if($checkedHash !== null && ! hash_equals($checkedHash, $user->password), 401, 'Please sign in again.');
            $id = (string) Str::uuid();
            $session = (object) ['id' => $id, 'user_id' => $user->id, 'device' => mb_substr((string) $request->userAgent(), 0, 180) ?: 'Unknown device',
                'persistent' => $remember, 'created_at' => now(), 'last_used_at' => now(), 'expires_at' => now()->addDays($remember ? 30 : 7)];
            $knownDevice = DB::table('user_sessions')->where(['user_id' => $user->id, 'device' => $session->device])->exists();
            DB::table('user_sessions')->insert((array) $session);
            if (! $knownDevice) {
                AccountMail::dispatch($user->email, 'New browser sign-in');
            }
            $user->record('Signed in');

            return $this->issue($user, $session);
        }, 3);
    }

    private function issue(User $user, object $s)
    {
        $refresh = bin2hex(random_bytes(48));
        DB::table('refresh_tokens')->insert(['digest' => hash('sha256', $refresh), 'session_id' => $s->id]);
        $now = now()->timestamp;
        $expiry = min($now + 60 * config('identity.ttl'), Carbon::parse($s->expires_at)->timestamp);
        $jwt = JWT::encode(['iss' => config('identity.issuer'), 'aud' => config('identity.audience'), 'iat' => $now, 'nbf' => $now, 'exp' => $expiry, 'sub' => (string) $user->id, 'sid' => $s->id, 'jti' => (string) Str::uuid()], $this->key(), 'HS256');

        return response()->json(['access_token' => $jwt, 'token_type' => 'Bearer', 'expires_in' => $expiry - $now, 'user' => new Profile($user)])
            ->withCookie($this->cookie($refresh, $s->persistent ? Carbon::parse($s->expires_at)->timestamp : 0));
    }

    public function cookie(string $value, int $expires): Cookie
    {
        return Cookie::create(self::COOKIE, $value, $expires, '/api', null, (bool) config('identity.secure_cookie'), true, false, 'strict');
    }

    public function refresh(Request $request)
    {
        $digest = hash('sha256', (string) $request->cookie(self::COOKIE));
        $hint = DB::table('refresh_tokens as t')->join('user_sessions as s', 's.id', '=', 't.session_id')->where('t.digest', $digest)->first(['s.id', 's.user_id']);
        $result = $hint ? DB::transaction(function () use ($hint, $digest) {
            $user = User::lockForUpdate()->find($hint->user_id);
            $s = DB::table('user_sessions')->where('id', $hint->id)->lockForUpdate()->first();
            if (! $s || $s->revoked_at || ! $user || $user->suspended || ! $user->email_verified_at || Carbon::parse($s->expires_at)->isPast()) {
                return null;
            }
            $t = DB::table('refresh_tokens')->where('digest', $digest)->lockForUpdate()->first();
            if (! $t) {
                return null;
            }
            if ($t->used_at) {
                $this->revoke($user, $s->id);
                $user->record('Refresh token reused');

                return null;
            }
            DB::table('refresh_tokens')->where('digest', $digest)->update(['used_at' => now()]);
            DB::table('user_sessions')->where('id', $s->id)->update(['last_used_at' => now()]);

            return $this->issue($user, $s);
        }, 3) : null;

        return $result ?? response()->json(['message' => 'Please sign in again.'], 401)->withCookie($this->cookie('', 1));
    }

    public function authenticate(Request $request): void
    {
        $key = $this->key();
        try {
            $jwt = JWT::decode($request->bearerToken() ?? '', new Key($key, 'HS256'));
        } catch (\UnexpectedValueException|\InvalidArgumentException|\DomainException $e) {
            abort(401, 'Please sign in again.');
        }
        abort_unless(($jwt->iss ?? null) === config('identity.issuer') && ($jwt->aud ?? null) === config('identity.audience') && isset($jwt->exp,$jwt->iat,$jwt->sub,$jwt->sid,$jwt->jti) && Str::isUuid($jwt->sid) && Str::isUuid($jwt->jti), 401, 'Please sign in again.');
        if (config('cache.default') === 'redis') {
            try {
                $denied = Cache::has('revoked:'.$jwt->sid);
            } catch (\Exception) {
                abort(503, 'Session verification is unavailable.');
            }
            abort_if($denied, 401, 'Please sign in again.');
        }
        $user = User::whereKey($jwt->sub)->where('suspended', false)->whereNotNull('email_verified_at')->first();
        abort_unless($user && DB::table('user_sessions')->where(['id' => $jwt->sid, 'user_id' => $user->id])->whereNull('revoked_at')->where('expires_at', '>', now())->exists(), 401, 'Please sign in again.');
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('device_session', $jwt->sid);
    }

    public function revoke(User $user, ?string $id = null): int
    {
        $q = DB::table('user_sessions')->where('user_id', $user->id)->whereNull('revoked_at');
        if ($id !== null) {
            $q->where('id', $id);
        }
        $ids = (clone $q)->pluck('id');
        $count = $q->update(['revoked_at' => now()]);
        if (config('cache.default') === 'redis') {
            DB::afterCommit(function () use ($ids) {
                foreach ($ids as $sid) {
                    Cache::put('revoked:'.$sid, true, now()->addMinutes(config('identity.ttl')));
                }
            });
        }

        return $count;
    }
}
