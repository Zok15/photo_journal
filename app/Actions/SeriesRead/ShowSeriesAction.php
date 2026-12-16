<?php

namespace App\Actions\SeriesRead;

use App\Models\Series;
use App\Services\Series\SeriesHttpCacheService;
use App\Services\Series\SeriesPhotoUrlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShowSeriesAction
{
    public function __construct(
        private SeriesPhotoUrlService $seriesPhotoUrlService,
        private SeriesHttpCacheService $seriesHttpCacheService
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public function execute(Request $request, Series $series, array $validated): JsonResponse
    {
        $canReview = $request->user()->can('manualPublish', $series);
        $canInspect = $request->user()->can('update', $series);
        $statusOnly = (bool) ($validated['status_only'] ?? false);
        $includeBlockingTags = (bool) ($validated['include_blocking_tags'] ?? false);
        if ($statusOnly) {
            $data = [
                'id' => (int) $series->id,
                'publication_status' => (string) $series->publication_status,
                'moderation_status' => (string) $series->moderation_status,
                'is_public' => (bool) $series->is_public,
            ];
            if ($canInspect && $includeBlockingTags) {
                $data['moderation_labels'] = array_values(array_filter(
                    (array) ($series->moderation_labels ?? []),
                    static fn ($value): bool => is_string($value) && trim($value) !== ''
                ));
            }

            return response()
                ->json([
                    'data' => $data,
                ])
                ->header('Cache-Control', 'private, no-store')
                ->header('Vary', 'Authorization, Accept');
        }

        $includePhotos = $request->boolean('include_photos');

        if ($includePhotos) {
            $limit = $validated['photos_limit'] ?? 30;
            $disk = (string) config('filesystems.default');

            $series->load([
                'photos' => fn ($query) => $query
                    ->with($canInspect ? ['metadata', 'moderation'] : ['metadata'])
                    ->orderByRaw('sort_order IS NULL')
                    ->orderBy('sort_order')
                    ->latest()
                    ->limit($limit),
            ]);

            $series->photos->each(function ($photo) use ($disk, $canReview, $canInspect): void {
                if ($canInspect && ($row = $photo->moderation)) {
                    $photo->setAttribute('review', $row->review($canReview));
                }

                $photo->setAttribute('preview_url', $this->seriesPhotoUrlService->resolvePreviewUrl(
                    $disk,
                    $photo->preview_path ?: $photo->path
                ));
                $photo->setAttribute('public_url', $this->seriesPhotoUrlService->resolvePublicUrl($disk, $photo->path));
            });
        }

        $series->loadCount('photos')->load('tags');

        $data = $series->toArray();
        if (! $canInspect) {
            unset($data['moderation_labels'], $data['moderation_reason'], $data['moderated_by']);
        } elseif ($includePhotos && $series->publication_status === Series::PUBLICATION_REJECTED) {
            $loaded = $series->photos->keyBy('id');
            $data['blocked_photos'] = $series->photos()->rejected()->with('moderation')
                ->get(['id', 'original_name', 'path', 'preview_path'])
                ->map(function ($photo) use ($loaded, $disk, $canReview) {
                    if ($visible = $loaded->get($photo->id)) {
                        return $visible->only(['id', 'original_name', 'preview_url']);
                    }

                    return $photo->only(['id', 'original_name']) + [
                        'preview_url' => $this->seriesPhotoUrlService->resolvePreviewUrl($disk, $photo->preview_path ?: $photo->path),
                        'review' => $photo->moderation->review($canReview),
                    ];
                });
        }
        $data['taken_at'] = DB::table('photos')
            ->leftJoin('photo_metadata', 'photo_metadata.photo_id', '=', 'photos.id')
            ->where('photos.series_id', (int) $series->id)
            ->max('photo_metadata.taken_at');

        $payload = [
            'data' => $data,
        ];

        if (! $includePhotos) {
            $cacheKey = $this->seriesHttpCacheService->buildSeriesShowCacheKey(
                (int) $request->user()->id,
                (int) $series->id,
                $validated
            );
            $payload = $this->seriesHttpCacheService->cachedPayload($cacheKey, static fn (): array => $payload, 'series.show');
        }

        $lastModified = $this->seriesHttpCacheService->latestTimestamp(
            $series->updated_at,
            $series->photos()->max('updated_at'),
            $series->tags()->max('tags.updated_at'),
        );

        if ($includePhotos) {
            return response()
                ->json($payload)
                ->header('Cache-Control', 'private, no-store')
                ->header('Vary', 'Authorization, Accept');
        }

        return $this->seriesHttpCacheService->respondWithConditionalJson($request, $payload, $lastModified);
    }
}
