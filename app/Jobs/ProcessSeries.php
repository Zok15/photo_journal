<?php

namespace App\Jobs;

use App\Actions\SeriesPhoto\RebuildSeriesTagsAction;
use App\Events\SeriesUploaded;
use App\Models\Series;
use App\Services\Series\SeriesModeration;
use App\Services\Series\SeriesPreviewGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessSeries implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1200;
    public int $tries = 5;
    public array $backoff = [15, 60, 120, 300];

    // Defaults must also exist when unserializing jobs queued before the migration.
    public int $revision = 0;
    public bool $upload = true;
    public int $cursor = 0;
    public array $scores = [];

    private const BATCH = 24;

    public function __construct(public int $seriesId, int $revision = 0, bool $upload = true, int $cursor = 0, array $scores = [])
    {
        $this->revision = $revision;
        $this->upload = $upload;
        $this->cursor = $cursor;
        $this->scores = $scores;
        $this->onQueue(config('queue.moderation_queue'));
        $this->afterCommit();
    }

    public function handle(): void
    {
        $series = Series::where('photos_revision', $this->revision)->find($this->seriesId);
        if (! $series) {
            return;
        }

        if ($this->upload) {
            // Complete delivery before starting the independently retried inference job.
            if (config('photo_processing.preview_enabled')) {
                $previews = app(SeriesPreviewGenerator::class);
                foreach ($series->photos()->whereNull('preview_path')->lazyById(100) as $photo) {
                    $previews->generateForPhoto($photo, config('filesystems.default'));
                }
            }
            if (! Series::whereKey($series->id)->where('photos_revision', $this->revision)->exists()) {
                return;
            }
            event(new SeriesUploaded($series));
            self::dispatch($series->id, $this->revision, false);
            return;
        }

        $tags = app(RebuildSeriesTagsAction::class);
        $cursor = $this->scores ? $this->cursor : 0;
        $photos = $series->photos()->where('id', '>', $cursor)->with(['metadata', 'moderation'])
            ->orderBy('id')->limit(self::BATCH + 1)->get();
        $scores = $this->scores;
        foreach ($photos->take(self::BATCH) as $photo) {
            $tags->accumulate($scores, $photo);
            $cursor = $photo->id;
        }
        if ($photos->count() > self::BATCH) {
            self::dispatch($series->id, $this->revision, false, $cursor, $scores);
            return;
        }

        $tags->save($series, $scores);
        $moderation = app(SeriesModeration::class);
        if (config('vision.enabled')) {
            $moderation->finish($series);
        } else {
            $moderation->unavailable($this->seriesId, $this->revision);
        }
    }

    public function failed(\Throwable $error): void
    {
        app(SeriesModeration::class)->unavailable($this->seriesId, $this->revision);
    }
}
