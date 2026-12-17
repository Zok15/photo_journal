<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Folder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ImportKeyController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->importKeys()->issued()->latest('id')->get();
    }

    public function parameters(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasVerifiedEmail(), 403);
        $data = $request->validate([
            'folder_id' => ['present', 'nullable', 'integer', Folder::ownedBy($user->id)],
        ]);

        $key = DB::transaction(function () use ($user, $data) {
            // Serialize first opens from multiple tabs, including the unfiled destination.
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $key = $user->importKeys()->where('folder_id', $data['folder_id'])->whereNotNull('secret')->first();
            if ($key) {
                return $key;
            }

            $secret = bin2hex(random_bytes(32));
            $key = $user->importKeys()->make([
                'name' => 'import',
                'folder_id' => $data['folder_id'],
                'digest' => hash('sha256', $secret),
            ]);
            $key->secret = $secret;
            $key->save();

            return $key;
        });

        return response()->json(['token' => $key->slug.'.'.$key->secret], $key->wasRecentlyCreated ? 201 : 200)
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasVerifiedEmail(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'folder_id' => ['nullable', 'integer', Folder::ownedBy($user->id)],
        ]);
        $secret = bin2hex(random_bytes(32));
        $key = $user->importKeys()->create($data + ['digest' => hash('sha256', $secret)]);

        return response()->json([
            'id' => $key->id,
            'slug' => $key->slug,
            'token' => $key->slug.'.'.$secret,
        ], 201)
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, int $id)
    {
        $request->user()->importKeys()->issued()->findOrFail($id)->delete();

        return response()->noContent();
    }
}
