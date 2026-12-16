<?php

namespace App\Actions\SeriesPhoto;

use App\Jobs\ProcessSeries;
use App\Models\Photo;
use App\Models\Series;
use App\Services\Series\SeriesCacheService;
use App\Services\Series\SeriesModeration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DestroySeriesPhotoAction
{
    public function __construct(private SeriesCacheService $seriesCacheService) {}

    /** @param list<int> $ids */
    public function execute(Series $series, array $ids, bool $rejectedOnly = false): void
    {
        $paths = DB::transaction(function () use ($series, $ids, $rejectedOnly) {
            $locked = Series::lockForUpdate()->findOrFail($series->id);
            $query = $locked->photos();
            if ($rejectedOnly) {
                $query->rejected();
            } else {
                $query->whereKey($ids);
            }

            $photos = $query->lockForUpdate()->get(['id', 'path', 'preview_path']);
            if ($rejectedOnly) {
                // A change since confirmation must never expand the deletion set.
                abort_if($locked->publication_status !== Series::PUBLICATION_REJECTED
                    || $photos->count() !== count($ids) || array_diff($photos->modelKeys(), $ids), 409);
            } else {
                abort_if($photos->isEmpty(), 404);
            }

            $deleted = $query->whereKey($photos->modelKeys())->delete();
            abort_if($deleted !== $photos->count(), 409);
            app(SeriesModeration::class)->photosChanged($locked, false);
            ProcessSeries::dispatch($locked->id, $locked->photos_revision, false);

            return $photos->flatMap(fn (Photo $photo) => [$photo->path, $photo->preview_path])->filter()->all();
        });

        Storage::disk(config('filesystems.default'))->delete($paths);
        $this->seriesCacheService->invalidateForSeries($series);
    }
}
