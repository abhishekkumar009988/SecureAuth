<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use ZxcvbnPhp\Zxcvbn;

class IdentityPolicy
{
    public function email(string $email): void
    {
        $domain = substr(strrchr($email, '@'), 1);
        static $blocked;
        $blocked ??= array_flip(file(resource_path('data/disposable-domains.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        $part = $domain;
        do {
            if (isset($blocked[$part])) {
                throw ValidationException::withMessages(['email' => 'Use a permanent email address.']);
            }
            $pos = strpos($part, '.');
            if ($pos === false) {
                break;
            }
            $part = substr($part, $pos + 1);
        } while ($part !== '');
        if (! config('identity.dns')) {
            return;
        }
        $records = @dns_get_record($domain, DNS_MX | DNS_A | DNS_AAAA);
        abort_if($records === false, 503, 'Email domain lookup is temporarily unavailable.');
        if (! $records || collect($records)->contains(fn ($r) => $r['type'] === 'MX' && in_array($r['target'] ?? '', ['', '.'], true))) {
            throw ValidationException::withMessages(['email' => 'This domain cannot receive email.']);
        }
    }

    public function password(string $password, string $email, string $name): void
    {
        $inputs = array_filter(array_merge(preg_split('/\s+/', $name), [strstr($email, '@', true)]));
        $predictable = collect($inputs)->contains(fn ($s) => mb_strlen($s) >= 4 && stripos($password, $s) !== false);
        if (strlen($password) > 72 || str_contains($password, "\0") || $predictable || (new Zxcvbn)->passwordStrength($password, array_values($inputs))['score'] < 3) {
            throw ValidationException::withMessages(['password' => 'Choose a stronger password without your name or email (maximum 72 bytes).']);
        }
        if (! config('identity.breach_check')) {
            return;
        }
        $sha = strtoupper(sha1($password));
        try {
            $response = Http::timeout(5)->withHeaders(['Add-Padding' => 'true'])->get('https://api.pwnedpasswords.com/range/'.substr($sha, 0, 5))->throw();
        } catch (\Exception) {
            abort(503, 'Password checks are temporarily unavailable. Please try again.');
        }
        foreach (preg_split('/\r?\n/', $response->body()) as $line) {
            [$suffix,$count] = array_pad(explode(':', $line, 2), 2, null);
            if ($suffix === substr($sha, 5) && (int) $count > 0) {
                throw ValidationException::withMessages(['password' => 'This password has appeared in a data breach. Choose another.']);
            }
        }
    }
}
