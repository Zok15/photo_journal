<?php

namespace App\Http\Middleware;

use App\Models\ImportKey;
use Closure;
use Illuminate\Http\Request;

class AuthenticateImport
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken() ?? '';
        if (str_contains($token, '|')) {
            $user = $request->user('sanctum');
            abort_unless($user, 401);
            abort_unless($user->hasVerifiedEmail(), 403);

            // Share the replay history across logins. This marker can never match a SHA-256 digest.
            $key = $user->importKeys()->firstOrCreate(
                ['digest' => 'account:'.$user->id],
                ['name' => 'account']
            );
            $key->setRelation('user', $user);
            $request->attributes->set('import_key', $key);
            $request->setUserResolver(fn () => $user);

            return $next($request);
        }

        // Existing pj_ tokens have no public identifier.
        [$slug, $secret] = str_starts_with($token, 'pj_')
            ? [null, $token]
            : explode('.', $token, 2) + [1 => ''];
        abort_if($secret === '', 401);

        $key = ImportKey::where('digest', hash('sha256', $secret))->first();
        abort_unless($key && ($slug === null || $key->slug === $slug), 401);
        abort_unless($key->user->hasVerifiedEmail(), 403);

        $key->last_used_at = now();
        $key->save();
        $request->attributes->set('import_key', $key);
        $request->setUserResolver(fn () => $key->user);

        return $next($request);
    }
}
