<?php

namespace App\Jobs;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AccountMail implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public string $email, public string $purpose, public string $id = '', public string $otp = '', public string $token = '')
    {
        $this->onQueue('identity')->afterCommit();
    }

    public function backoff(): array
    {
        return [5, 20, 60];
    }

    public function handle(): void
    {
        $reset = $this->purpose === 'reset';
        $code = '';
        if ($this->id) {
            $challenge = DB::table('verification_challenges')
                ->where('id', $this->id)->where('created_at', '>', now()->subMinutes(15))
                ->first(['created_at', 'attempts']);
            if (! $challenge) {
                return;
            }
            if ($this->purpose === 'verify' && $challenge->attempts < 5 && Carbon::parse($challenge->created_at)->gt(now()->subMinutes(5))) {
                $code = $this->otp;
            }
        }
        $subject = match ($this->purpose) {
            'reset' => 'Reset your password', 'verify','change_email' => 'Verify your email', default => $this->purpose
        };
        $url = config('identity.origin').($reset ? '/reset' : '/verify-link').'#'.rawurlencode($this->token);
        Mail::send('mail.account', ['subject' => $subject, 'code' => $code, 'url' => $this->id ? $url : null], fn ($m) => $m->to($this->email)->subject($subject.' · SecureAuth'));
    }
}
