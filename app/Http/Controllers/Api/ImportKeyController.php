<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Folder;
use Illuminate\Http\Request;

class ImportKeyController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->importKeys()->issued()->latest('id')->get();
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
