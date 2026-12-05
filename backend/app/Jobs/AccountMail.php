<?php

namespace App\Jobs;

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
        if ($this->id && ! DB::table('verification_challenges')->where('id', $this->id)->where('created_at', '>', now()->subMinutes($reset ? 15 : 5))->exists()) {
            return;
        }
        $subject = match ($this->purpose) {
            'reset' => 'Reset your password', 'verify','change_email' => 'Verify your email', default => $this->purpose
        };
        $url = config('identity.origin').($reset ? '/reset' : '/verify-link').'#'.rawurlencode($this->token);
        Mail::send('mail.account', ['subject' => $subject, 'code' => $reset ? '' : $this->otp, 'url' => $this->id ? $url : null], fn ($m) => $m->to($this->email)->subject($subject.' · SecureAuth'));
    }
}
