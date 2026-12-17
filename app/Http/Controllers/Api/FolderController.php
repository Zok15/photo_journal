<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Folder;
use App\Models\Series;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FolderController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'data' => $user->folders()->withCount('series')->orderBy('sort_order')->orderBy('id')->get(),
            'unfiled_count' => $user->series()->inFolder('none')->count(),
        ]);
    }

    private function name(Request $request, ?Folder $folder = null): string
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120',
                Rule::unique('folders')->where('user_id', $request->user()->id)->ignore($folder?->id)],
        ])['name'];
    }

    public function store(Request $request)
    {
        $folders = $request->user()->folders();

        return $folders->create([
            'name' => $this->name($request),
            'sort_order' => $folders->max('sort_order') + 1,
        ]);
    }

    public function update(Request $request, Folder $folder)
    {
        abort_unless($folder->user_id === $request->user()->id, 404);
        $folder->update(['name' => $this->name($request, $folder)]);

        return $folder;
    }

    public function destroy(Request $request, Folder $folder)
    {
        abort_unless($folder->user_id === $request->user()->id, 404);
        $folder->delete();

        return response()->noContent();
    }

    public function reorder(Request $request)
    {
        $ids = $request->validate([
            'folder_ids' => ['required', 'array', 'list', 'size:'.$request->user()->folders()->count()],
            'folder_ids.*' => ['integer', 'distinct', Folder::ownedBy($request->user()->id)],
        ])['folder_ids'];

        DB::transaction(function () use ($request, $ids) {
            foreach ($ids as $position => $id) {
                $request->user()->folders()->whereKey($id)->update(['sort_order' => $position]);
            }
        });

        return response()->noContent();
    }

    public function membership(Request $request, Series $series)
    {
        abort_unless($series->user_id === $request->user()->id, 404);

        return ['folder_ids' => $series->folders()->pluck('folders.id')];
    }

    public function sync(Request $request, Series $series)
    {
        abort_unless($series->user_id === $request->user()->id, 404);
        $data = $request->validate([
            'folder_ids' => ['present', 'array', 'list'],
            'folder_ids.*' => ['integer', 'distinct', Folder::ownedBy($request->user()->id)],
        ]);
        DB::transaction(fn () => $series->folders()->sync($data['folder_ids']));

        return response()->noContent();
    }

    public function assign(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'folder_ids' => ['required', 'array', 'list'],
            'folder_ids.*' => ['integer', 'distinct', Folder::ownedBy($user->id)],
            'series_ids' => ['required', 'array', 'list', 'max:100'],
            'series_ids.*' => ['integer', 'distinct'],
        ]);

        DB::transaction(function () use ($data, $user) {
            $series = $user->series()->whereKey($data['series_ids'])->lockForUpdate()->get();
            abort_unless($series->count() === count($data['series_ids']), 404);
            foreach ($series as $item) {
                $item->folders()->syncWithoutDetaching($data['folder_ids']);
            }
        });

        return response()->noContent();
    }
}
