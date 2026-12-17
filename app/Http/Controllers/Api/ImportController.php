<?php

namespace App\Http\Controllers\Api;

use App\Actions\Series\StoreSeriesAction;
use App\Actions\SeriesPhoto\StoreSeriesPhotosAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportSeriesRequest;
use App\Http\Requests\StoreSeriesPhotosRequest;
use App\Models\ImportKey;
use App\Models\Series;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportController extends Controller
{
    public function folders(Request $request)
    {
        $key = $request->attributes->get('import_key');

        if ($key->unfiled_only) {
            return [];
        }

        return $key->user->folders()
            ->when($key->folder_id, fn ($query, $id) => $query->whereKey($id))
            ->orderBy('sort_order')->get(['id', 'name']);
    }

    public function store(ImportSeriesRequest $request, StoreSeriesAction $action)
    {
        $key = $request->attributes->get('import_key');
        $data = $request->validated();
        abort_if($key->unfiled_only && (isset($data['folder_key']) || isset($data['folder_id'])), 403);
        $folderId = $data['folder_id'] ?? $key->folder_id;
        if (isset($data['folder_key'])) {
            $folder = $key->user->folders()->findOrFail(Str::afterLast($data['folder_key'], '-'));
            abort_unless($folder->slug === $data['folder_key'], 404);
            $folderId = $folder->id;
        }
        abort_if($key->folder_id && $key->folder_id !== (int) $folderId, 403);
        $data['folder_ids'] = $folderId ? [(int) $folderId] : [];

        if (isset($data['external_id'])) {
            // Keep identifiers case-sensitive regardless of database collation.
            $data['external_id'] = hash('sha256', $data['external_id']);
        }

        $create = function () use ($request, $action, $key, $data) {
            if (isset($data['external_id'])) {
                $existing = DB::table('series_imports')->where('import_key_id', $key->id)
                    ->where('external_id', $data['external_id'])->value('series_id');
                if ($existing) {
                    return $this->result($key, $key->series()->findOrFail($existing), replayed: true);
                }
            }

            $result = $action->execute($key->user_id, $data, $request->file('photos'), config('filesystems.default'), key: $key);
            if ($result['status'] !== 201) {
                return response()->json($result['payload'], $result['status']);
            }

            return $this->result($key, Series::findOrFail($result['payload']['id']), $result);
        };

        if (! isset($data['external_id'])) {
            return $create();
        }

        $lock = Cache::lock('import:'.$key->id.':'.$data['external_id'], 900);

        return $lock->get($create) ?: response()->json(['message' => 'Import in progress.'], 409);
    }

    public function show(Request $request, int $id)
    {
        $key = $request->attributes->get('import_key');

        return $this->result($key, $key->series()->findOrFail($id));
    }

    public function photos(StoreSeriesPhotosRequest $request, int $id, StoreSeriesPhotosAction $action)
    {
        $key = $request->attributes->get('import_key');
        $series = $key->series()->findOrFail($id);
        $result = $action->execute($series, $request->file('photos'), config('filesystems.default'));

        return $this->result($key, $series->refresh(), $result);
    }

    private function result(ImportKey $key, Series $series, array $result = [], bool $replayed = false)
    {
        $payload = $result['payload'] ?? [];

        return response()->json([
            'id' => $series->id,
            'slug' => $series->slug,
            'folder_id' => $key->folder_id ?? $series->folders()->orderBy('folders.id')->value('folders.id'),
            'publication_status' => $series->publication_status,
            'photos_count' => $series->photos()->count(),
            'photos_created' => count($payload['photos_created'] ?? []),
            'photos_failed' => $payload['photos_failed'] ?? [],
            'replayed' => $replayed,
        ], $result['status'] ?? 200);
    }
}
