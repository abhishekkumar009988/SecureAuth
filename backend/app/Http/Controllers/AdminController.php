<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Sessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class AdminController extends Controller
{
    private function fields(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'suspended' => $u->suspended, 'role' => $u->getRoleNames()->first() ?? 'user'];
    }

    public function users(Request $r)
    {
        $search = $r->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';

        return User::with('roles')->when($search, fn ($b) => $b->where(fn ($q) => $q->where('email', 'like', "%$search%")->orWhere('name', 'like', "%$search%")))->orderBy('id')->paginate(20)->through($this->fields(...));
    }

    public function show(User $user)
    {
        return $this->fields($user);
    }

    public function stats()
    {
        return ['users' => User::count(), 'verified' => User::whereNotNull('email_verified_at')->count(), 'active_sessions' => DB::table('user_sessions')->whereNull('revoked_at')->where('expires_at', '>', now())->count()];
    }

    public function activity()
    {
        return DB::table('activity_logs')->orderByDesc('id')->paginate(30);
    }

    public function edit(Request $r, User $user, Sessions $sessions)
    {
        $op = $r->route('op');
        abort_if($r->user()->is($user), 422, 'Use your own account settings.');
        $v = match ($op) {
            'roles' => $r->validate(['role' => 'required|in:admin,user']),
            'status' => $r->validate(['suspended' => 'required|boolean']),
            default => [],
        };
        DB::transaction(function () use ($r, $user, $sessions, $v, $op) {
            $actor = User::lockForUpdate()->findOrFail($r->user()->id);
            abort_unless(! $actor->suspended && $actor->hasRole('admin'), 403);
            $u = User::lockForUpdate()->findOrFail($user->id);
            if ($op === 'roles') {
                $u->syncRoles([Role::findOrCreate($v['role'], 'web')]);
            }
            if ($op === 'status') {
                $u->forceFill(['suspended' => $v['suspended']])->save();
            }
            $sessions->revoke($u);
            $actor->record("Admin: $op for account ".$u->id);
            $u->record('Account updated by administrator');
        }, 3);

        return $this->fields($user->fresh());
    }
}
