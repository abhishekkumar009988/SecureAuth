<?php

namespace App\Http\Controllers;

use App\Http\Resources\Profile;
use App\Models\User;
use App\Services\Sessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;

class AccountController extends Controller
{
    public function user(Request $r)
    {
        return new Profile($r->user());
    }

    public function profile(Request $r)
    {
        $v = $r->validate(['name' => 'required|string|max:100', 'version' => 'required|integer|min:1']);
        $count = User::whereKey($r->user()->id)->where('version', $v['version'])->update(['name' => $v['name'], 'version' => DB::raw('version + 1')]);
        abort_unless($count, 409, 'Your profile changed. Reload and try again.');
        $r->user()->record('Profile updated');

        return new Profile($r->user()->fresh());
    }

    public function sessions(Request $r)
    {
        $rows = DB::table('user_sessions')->where('user_id', $r->user()->id)->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('last_used_at')->paginate(20, ['id', 'device', 'last_used_at', 'created_at']);
        $rows->through(function ($s) use ($r) {
            $s->current = $s->id === $r->attributes->get('device_session');

            return $s;
        });

        return $rows;
    }

    public function revoke(Request $r, string $id, Sessions $sessions)
    {
        abort_unless($sessions->revoke($r->user(), $id), 404);
        $r->user()->record('Device signed out');

        return response()->noContent();
    }

    public function activity(Request $r)
    {
        return DB::table('activity_logs')->where('user_id', $r->user()->id)->orderByDesc('id')->paginate(20, ['id', 'event', 'created_at']);
    }

    public function preferences(Request $r)
    {
        if ($r->isMethod('patch')) {
            $r->validate(['theme' => 'required|in:dark,light,system']);
            $r->user()->forceFill(['theme' => $r->theme])->save();
        }

        return ['theme' => $r->user()->theme];
    }

    public function avatar(Request $r)
    {
        $disk = Storage::disk(config('identity.disk'));
        if ($r->isMethod('get')) {
            abort_unless($r->user()->avatar && $disk->exists($r->user()->avatar), 404);

            return $disk->response($r->user()->avatar, 'avatar.webp', ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store'], 'inline');
        }
        $path = null;
        if ($r->isMethod('post')) {
            $r->validate(['avatar' => ['required', File::types(['jpg', 'jpeg', 'png', 'webp'])->max('2mb'), 'extensions:jpg,jpeg,png,webp', 'dimensions:max_width=2400,max_height=2400']]);
            $image = @imagecreatefromstring(file_get_contents($r->file('avatar')->getRealPath()));
            abort_unless($image, 422, 'Choose a valid JPG, PNG or WebP.');
            $width = min(480, imagesx($image));
            $image = imagescale($image, $width);
            ob_start();
            $encoded = imagewebp($image, null, 86);
            $bytes = ob_get_clean();
            abort_unless($encoded && $bytes, 422, 'Could not read this image.');
            $path = 'avatars/'.$r->user()->id.'/'.Str::uuid().'.webp';
            abort_unless($disk->put($path, $bytes, 'private'), 503, 'Photo storage unavailable.');
        }
        try {
            $old = DB::transaction(function () use ($r, $path) {
                $u = User::lockForUpdate()->findOrFail($r->user()->id);
                $old = $u->avatar;
                $u->avatar = $path;
                $u->save();

                return $old;
            }, 3);
        } catch (\Throwable $e) {
            if ($path) {
                $disk->delete($path);
            } throw $e;
        }
        if ($old) {
            $disk->delete($old);
        }

        return new Profile($r->user()->fresh());
    }
}
