<?php

namespace App\Actions\Series;

use App\Models\ImportKey;
use App\Models\Series;
use App\Services\PhotoBatchUploader;
use App\Services\Series\SeriesCacheService;
use Illuminate\Support\Facades\DB;

class StoreSeriesAction
{
    public function __construct(
        private PhotoBatchUploader $photoBatchUploader,
        private SeriesCacheService $seriesCacheService
    ) {
    }

    /**
     * @param array<string, mixed> $validated
     * @param array<int, \Illuminate\Http\UploadedFile> $files
     * @return array{status:int, payload:array<string,mixed>}
     */
    public function execute(
        int $userId,
        array $validated,
        array $files,
        string $disk,
        bool $deferPostUploadJobs = false,
        ?ImportKey $key = null
    ): array {
        $requestedPublic = (bool) ($validated['is_public'] ?? false);

        $series = new Series([
            'user_id' => $userId,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'is_public' => false,
        ]);
        if ($requestedPublic) {
            $series->requestModeration();
        }

        DB::transaction(function () use ($series, $validated, $key) {
            $series->save();
            $series->folders()->attach($validated['folder_ids'] ?? []);
            $key?->series()->attach($series->id, ['external_id' => $validated['external_id'] ?? null]);
        });
        $uploadResult = $this->photoBatchUploader->uploadToSeries($series, $files, $disk, $deferPostUploadJobs);
        $created = $uploadResult['created'];
        $failed = $uploadResult['failed'];

        if (count($created) === 0) {
            $series->delete();

            return [
                'status' => 422,
                'payload' => [
                    'message' => 'No photos were saved.',
                    'photos_failed' => $failed,
                ],
            ];
        }

        $series->refresh();
        $this->seriesCacheService->invalidate($userId, (int) $series->id);

        return [
            'status' => 201,
            'payload' => [
                'id' => $series->id,
                'slug' => $series->slug,
                'status' => 'queued',
                'photos_created' => $created,
                'photos_failed' => $failed,
                'tags_sync' => $deferPostUploadJobs ? 'deferred' : 'queued',
                'publication_status' => $series->publication_status,
                'moderation_status' => $series->moderation_status,
            ],
        ];
    }
}
