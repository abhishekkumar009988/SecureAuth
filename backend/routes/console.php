<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Spatie\Permission\Models\Role;

Artisan::command('identity:admin {email}', function () {
    $user = User::whereEmail(mb_strtolower($this->argument('email')))->whereNotNull('email_verified_at')->where('suspended', false)->firstOrFail();
    $user->syncRoles([Role::findOrCreate('admin', 'web')]);
    $user->record('Administrator role granted by CLI');
    $this->info('Administrator role assigned.');
});
Artisan::command('identity:prune', function () {
    DB::table('verification_challenges')->where('created_at', '<', now()->subMinutes(15))->delete();
    DB::table('user_sessions')->where('expires_at', '<', now())->delete();
    DB::table('activity_logs')->where('created_at', '<', now()->subDays(90))->delete();
});
Schedule::command('identity:prune')->daily()->withoutOverlapping();
