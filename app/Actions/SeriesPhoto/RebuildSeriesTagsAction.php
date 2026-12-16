<?php

namespace App\Actions\SeriesPhoto;

use App\Models\Series;
use App\Models\Photo;
use App\Services\PhotoAutoTagger;
use Illuminate\Support\Facades\DB;

class RebuildSeriesTagsAction
{
    public function __construct(private PhotoAutoTagger $photoAutoTagger)
    {
    }

    /**
     * @return array{processed:int, failed:int, tags_count:int, vision_enabled:bool, vision_healthy:bool}
     */
    public function execute(Series $series): array
    {
        $failed = 0;
        $scores = [];
        foreach ($series->photos()->with(['metadata', 'moderation'])->lazyById(100) as $photo) {
            try {
                $this->accumulate($scores, $photo);
            } catch (\Throwable $error) {
                report($error);
                $failed++;
            }
        }
        if (! $failed) {
            $this->save($series, $scores);
        }

        return [
            'processed' => $scores['count'] ?? 0,
            'failed' => $failed,
            'tags_count' => $series->tags()->count(),
            'vision_enabled' => config('vision.enabled'),
            'vision_healthy' => config('vision.enabled') && !$failed,
        ];
    }

    public function accumulate(array &$scores, Photo $photo): void
    {
        $groups = $this->photoAutoTagger->candidates($photo, config('filesystems.default'));
        foreach ($groups['visual'] as $tag => $score) {
            $scores['visual'][$tag] = ($scores['visual'][$tag] ?? 0) + 1 + $score;
        }
        foreach (['keywords', 'metadata'] as $group) {
            foreach ($groups[$group] as $tag) {
                $scores[$group][$tag] = ($scores[$group][$tag] ?? 0) + 1;
            }
        }
        $scores['count'] = ($scores['count'] ?? 0) + 1;
    }

    public function save(Series $series, array $scores): void
    {
        $count = $scores['count'] ?? 0;
        unset($scores['count']);
        $scores += ['visual' => [], 'keywords' => [], 'metadata' => []];
        foreach ($scores as $group => $votes) {
            ksort($votes, SORT_STRING);
            arsort($votes, SORT_NUMERIC);
            $scores[$group] = $votes;
        }

        // A weak visual tag needs a second photo in a multi-photo series.
        $visual = $scores['visual'];
        if ($count > 1) {
            $visual = array_filter($visual, static fn (float $votes): bool => $votes >= 1.5);
        }
        $metadata = array_slice($scores['metadata'], 0, 6, true);
        $subjects = $visual + array_slice($scores['keywords'], 0, 5, true);
        $ranked = array_slice(array_diff_key($subjects, $metadata), 0, PhotoAutoTagger::MAX_TAGS - count($metadata), true);
        $names = array_map('strval', array_keys($ranked + $metadata));
        DB::transaction(function () use ($series, $names) {
            $locked = Series::query()->lockForUpdate()->find($series->id);
            if ($locked && $locked->photos_revision === $series->photos_revision) {
                $this->photoAutoTagger->syncSeriesTags($locked, $names);
            }
        });
    }
}
