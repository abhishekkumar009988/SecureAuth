<?php

namespace App\Services;

use App\Jobs\AccountMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Challenges
{
    public function issue(User $user, string $purpose, ?string $destination = null): bool
    {
        return DB::transaction(function () use ($user, $purpose, $destination) {
            $actor = User::lockForUpdate()->findOrFail($user->id);
            if ($purpose === 'verify' && $actor->email_verified_at) {
                return false;
            }
            $q = DB::table('verification_challenges')->where(['user_id' => $actor->id, 'purpose' => $purpose]);
            $previous = (clone $q)->first();
            if ($previous && Carbon::parse($previous->created_at)->gt(now()->subMinute())) {
                return false;
            }
            $q->delete();
            $id = (string) Str::uuid();
            $code = (string) random_int(100000, 999999);
            $token = bin2hex(random_bytes(32));
            $email = $destination ?? $actor->email;
            DB::table('verification_challenges')->insert(['id' => $id, 'user_id' => $actor->id, 'purpose' => $purpose, 'email' => $email, 'otp_hash' => $this->digest($id, $code), 'link_hash' => hash('sha256', $token), 'created_at' => now()]);
            AccountMail::dispatch($email, $purpose, $id, $code, $token);

            return true;
        }, 3);
    }

    private function digest(string $id, string $code): string
    {
        return hash_hmac('sha256', $id.'|'.$code, config('app.key'));
    }

    public function consume(string $purpose, callable $apply, ?string $token = null, ?string $email = null, ?string $code = null): void
    {
        $q = DB::table('verification_challenges');
        if ($token !== null) {
            $q->where('link_hash', hash('sha256', $token));
        } else {
            $q->where('email', $email);
        }
        $purposes = $purpose === 'email_link' ? ['verify', 'change_email'] : [$purpose];
        $candidate = (clone $q)->whereIn('purpose', $purposes)->first();
        $ok = $candidate && DB::transaction(function () use ($candidate, $purposes, $code, $apply) {
            $user = User::lockForUpdate()->find($candidate->user_id);
            $row = DB::table('verification_challenges')->where('id', $candidate->id)->lockForUpdate()->first();
            if (! $user || ! $row || ! in_array($row->purpose, $purposes, true) || $user->suspended) {
                return false;
            }
            if ($row->purpose !== 'change_email' && $row->email !== $user->email) {
                return false;
            }
            if (Carbon::parse($row->created_at)->lte(now()->subMinutes($code === null ? 15 : 5))) {
                return false;
            }
            if ($code !== null) {
                if ($row->attempts >= 5) {
                    return false;
                }
                if (! hash_equals($row->otp_hash, $this->digest($row->id, $code))) {
                    DB::table('verification_challenges')->where('id', $row->id)->increment('attempts');

                    return false;
                }
            }
            DB::table('verification_challenges')->where('id', $row->id)->delete();
            $apply($user, $row);

            return true;
        }, 3);
        if (! $ok) {
            throw ValidationException::withMessages([$code === null ? 'token' : 'code' => 'This code or link is invalid or has expired.']);
        }
    }
}
