<?php

namespace App\Services;

use App\Models\Photo;
use App\Models\PhotoModeration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class PhotoAnalysis
{
    public function __construct(
        private VisionTaggerClient $client,
        private ModerationPolicy $policy,
    ) {}

    public function analyze(Photo $photo, string $disk): PhotoModeration
    {
        // Photo files are immutable. Renaming changes only original_name.
        $row = $photo->moderation;
        $identity = [
            'model' => config('moderation.model'),
            'model_version' => config('moderation.revision'),
            'vision_version' => config('vision.model_version'),
        ];
        if (! $row || array_diff_assoc($identity, $row->getAttributes())) {
            $storage = Storage::disk($disk);
            $path = $photo->preview_path ?: $photo->path;
            $bytes = $storage->get($path);
            if (! $bytes && $path !== $photo->path) {
                $path = $photo->path;
                $bytes = $storage->get($path);
            }
            if (! $bytes) {
                throw new \RuntimeException('Cannot read image');
            }
            $hash = hash('sha256', $bytes);

            $ttl = (int) config('vision.timeout_seconds') + 10;
            $row = Cache::lock("photo-analysis:$hash", $ttl)->block($ttl, function () use ($identity, $hash, $bytes, $path, $photo) {
                // Reuse only model output. A reviewer's decision belongs to one photo.
                $match = PhotoModeration::where($identity)->where('content_hash', $hash)->first();
                if ($match) {
                    $scores = $match->scores;
                    $visual = $match->visual_tags;
                } else {
                    $response = $this->client->detectTags($bytes, $path);
                    $scores = $response['moderation']['scores'];
                    $visual = $response['scores'];
                }

                return PhotoModeration::updateOrCreate(['photo_id' => $photo->id],
                    $identity + ['content_hash' => $hash, 'scores' => $scores, 'visual_tags' => $visual]
                    + $this->policy->evaluate($scores));
            });
            $photo->setRelation('moderation', $row);
        } elseif ($row->policy_version !== ModerationPolicy::version()) {
            $row->fill($this->policy->evaluate($row->scores));
            $row->save();
        }

        return $row;
    }
}
