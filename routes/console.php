<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('outbox:poll')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('tags:cleanup-garbage-auto')
    ->everyThirtyMinutes()
    ->withoutOverlapping();

Schedule::command('seo:build-showcase')
    ->dailyAt('03:15')
    ->withoutOverlapping();

Artisan::command('moderation:recheck {series}', function () {
    $series = (new App\Models\Series)->resolveRouteBinding($this->argument('series'));
    if (! $series || ! config('vision.enabled')) {
        $this->error('Unknown series or vision disabled.');

        return 1;
    }

    return Illuminate\Support\Facades\DB::transaction(function () use ($series) {
        $locked = App\Models\Series::lockForUpdate()->findOrFail($series->id);
        if ($locked->moderated_by || $locked->publication_status === App\Models\Series::PUBLICATION_DRAFT || ! $locked->photos()->exists()) {
            $this->error('Skipped manual decision, draft or empty series.');

            return 1;
        }

        $locked->requestModeration();
        $locked->save();
        App\Jobs\ProcessSeries::dispatch($locked->id, $locked->photos_revision, false);
        Illuminate\Support\Facades\DB::afterCommit(fn () => app(App\Services\Series\SeriesCacheService::class)->invalidateForSeries($locked));

        return 0;
    });
})->purpose('Hide and recheck one series by slug or ID');
