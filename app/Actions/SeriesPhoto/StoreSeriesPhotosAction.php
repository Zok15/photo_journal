<?php

namespace App\Actions\SeriesPhoto;

use App\Models\Series;
use App\Services\PhotoBatchUploader;
use App\Services\Series\SeriesCacheService;

class StoreSeriesPhotosAction
{
    public function __construct(
        private PhotoBatchUploader $photoBatchUploader,
        private SeriesCacheService $seriesCacheService
    ) {}

    /**
     * @param  array<int, \Illuminate\Http\UploadedFile>  $files
     * @return array{status:int, payload:array<string,mixed>}
     */
    public function execute(Series $series, array $files, string $disk, bool $deferPostUploadJobs = false): array
    {
        $uploadResult = $this->photoBatchUploader->uploadToSeries($series, $files, $disk, $deferPostUploadJobs);
        $created = $uploadResult['created'];
        $failed = $uploadResult['failed'];

        if (count($created) === 0) {
            return [
                'status' => 422,
                'payload' => [
                    'message' => 'No photos were saved.',
                    'photos_failed' => $failed,
                ],
            ];
        }

        $this->seriesCacheService->invalidateForSeries($series);

        return [
            'status' => 201,
            'payload' => [
                'photos_created' => $created,
                'photos_failed' => $failed,
                'tags_sync' => $deferPostUploadJobs ? 'deferred' : 'queued',
            ],
        ];
    }
}
