<?php

namespace App\Actions\Series;

use App\Jobs\ProcessSeries;
use App\Models\Series;
use App\Services\Series\SeriesCacheService;
use Illuminate\Support\Facades\DB;

class UpdateSeriesAction
{
    public function __construct(private SeriesCacheService $seriesCacheService) {}

    /**
     * @param  array<string, mixed>  $validated
     * @return array{data:Series}
     */
    public function execute(Series $series, array $validated): array
    {
        $requestedPublic = array_key_exists('is_public', $validated) ? (bool) $validated['is_public'] : null;
        unset($validated['is_public']);

        $series = DB::transaction(function () use ($series, $validated, $requestedPublic) {
            $locked = Series::lockForUpdate()->findOrFail($series->id);
            $locked->fill($validated);
            if ($requestedPublic === true && ! $locked->isPublished() && ! $locked->manuallyRejected()) {
                $locked->requestModeration();
                ProcessSeries::dispatch($locked->id, $locked->photos_revision, false);
            } elseif ($requestedPublic === false && ! $locked->manuallyRejected()) {
                $locked->is_public = false;
                $locked->publication_status = Series::PUBLICATION_DRAFT;
                $locked->publication_requested_at = null;
            }
            $locked->save();

            return $locked;
        });

        $this->seriesCacheService->invalidateForSeries($series);

        return [
            'data' => $series->fresh()->loadCount('photos')->load('tags'),
        ];
    }
}
