<?php

namespace App\Services\Series;

use App\Jobs\ProcessSeries;
use App\Models\PhotoModeration;
use App\Models\Series;
use App\Services\ModerationPolicy;
use Illuminate\Support\Facades\DB;

class SeriesModeration
{
    public function __construct(private SeriesCacheService $cache) {}

    // Call while holding the series lock, in the same transaction as the mutation.
    public function photosChanged(Series $series, bool $added): void
    {
        $series->photos_revision++;
        if (! $added && ! $series->photos()->exists()) {
            $series->is_public = false;
            $series->publication_status = Series::PUBLICATION_DRAFT;
            $series->publication_requested_at = null;
            $series->moderation_labels = [];
            $series->moderation_reason = null;
        } elseif (! $series->manuallyRejected() && (
            ($added && $series->isPublished())
            || ($series->publication_requested_at && $series->publication_status === Series::PUBLICATION_REJECTED)
        )) {
            $series->requestModeration();
        }
        $series->updated_at = now()->addSecond();
        $series->save();
    }

    public function decideSeries(Series $series, int $userId, bool $publish, ?string $reason = null): void
    {
        DB::transaction(function () use ($series, $userId, $publish, $reason) {
            $locked = Series::lockForUpdate()->findOrFail($series->id);
            $locked->forceFill([
                'is_public' => $publish,
                'publication_status' => $publish ? Series::PUBLICATION_PUBLISHED : Series::PUBLICATION_REJECTED,
                'moderation_status' => $publish ? Series::MODERATION_MANUAL_APPROVED : Series::MODERATION_REJECTED,
                'moderation_reason' => $reason ?? 'manual',
                'moderation_labels' => [],
                'publication_requested_at' => $locked->publication_requested_at ?? now(),
                'moderated_at' => now(),
                'moderated_by' => $userId,
            ])->save();
        });
        $this->cache->invalidateForSeries($series);
    }

    public function decidePhoto(Series $series, int $photoId, int $userId, string $status): void
    {
        DB::transaction(function () use ($series, $photoId, $userId, $status) {
            $locked = Series::lockForUpdate()->findOrFail($series->id);
            $photo = $locked->photos()->findOrFail($photoId);
            $review = $photo->moderation()->lockForUpdate()->firstOrFail();
            $review->update(['manual_status' => $status, 'moderated_by' => $userId, 'moderated_at' => now()]);
            if ($locked->publication_status === Series::PUBLICATION_DRAFT || $locked->manuallyRejected()) {
                return;
            }

            $locked->requestModeration();
            if (! $this->applyPhotoDecisions($locked)) {
                $locked->save();
                ProcessSeries::dispatch($locked->id, $locked->photos_revision, false);
            }
        });
        $this->cache->invalidateForSeries($series);
    }

    public function unavailable(int $seriesId, int $revision): void
    {
        DB::transaction(function () use ($seriesId, $revision) {
            $series = Series::where('photos_revision', $revision)
                ->where('publication_status', Series::PUBLICATION_PENDING_MODERATION)
                ->lockForUpdate()->find($seriesId);
            if (! $series) {
                return;
            }
            $series->forceFill([
                'is_public' => false,
                'publication_status' => Series::PUBLICATION_DRAFT,
                'publication_requested_at' => null,
                'moderation_reason' => 'moderation_unavailable',
            ])->save();
            DB::afterCommit(fn () => $this->cache->invalidateForSeries($series));
        });
    }

    public function finish(Series $snapshot): void
    {
        DB::transaction(function () use ($snapshot) {
            $series = Series::lockForUpdate()->find($snapshot->id);
            if (! $series || $series->photos_revision !== $snapshot->photos_revision
                || $series->publication_status !== Series::PUBLICATION_PENDING_MODERATION) {
                return;
            }
            if ($this->applyPhotoDecisions($series)) {
                DB::afterCommit(fn () => $this->cache->invalidateForSeries($series));
            }
        });
    }

    private function applyPhotoDecisions(Series $series): bool
    {
        $rows = PhotoModeration::whereIn('photo_id', $series->photos()->select('id'))
            ->where('model', config('moderation.model'))
            ->where('model_version', config('moderation.revision'))
            ->where('vision_version', config('vision.model_version'))
            ->where('policy_version', ModerationPolicy::version())
            ->get(['status', 'reasons', 'manual_status']);
        if ($rows->isEmpty() || $rows->count() !== $series->photos()->count()) {
            return false;
        }

        $labels = $rows->flatMap(fn ($row) => $row->blockingReasons())->unique()->values()->all();
        $series->forceFill([
            'is_public' => ! $labels,
            'publication_status' => $labels ? Series::PUBLICATION_REJECTED : Series::PUBLICATION_PUBLISHED,
            'moderation_status' => $labels ? Series::MODERATION_REJECTED : Series::MODERATION_APPROVED,
            'moderation_labels' => $labels,
            'moderation_reason' => $labels ? 'photo_rejected' : null,
            'moderated_by' => null,
            'moderated_at' => now(),
        ])->save();

        return true;
    }
}
