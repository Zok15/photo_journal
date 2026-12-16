<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * HTTP-клиент внешнего vision-сервиса для определения тегов по изображению.
 */
class VisionTaggerClient
{
    public function detectTags(string $bytes, string $path): array
    {
        if (! config('vision.enabled')) {
            throw new \LogicException('Vision is disabled');
        }

        $data = Http::timeout((int) config('vision.timeout_seconds', 20))
            ->acceptJson()
            ->attach('image', $bytes, basename($path))
            ->post((string) config('vision.url'), ['schema' => '5'])
            ->throw()->json();

        $moderation = $data['moderation'] ?? [];
        $tags = $data['tags'] ?? null;
        if (($moderation['model'] ?? null) !== config('moderation.model')
            || ($moderation['version'] ?? null) !== config('moderation.revision')
            || ! is_array($tags) || ! array_is_list($tags)) {
            throw new \UnexpectedValueException('Invalid vision response or model revision');
        }
        $this->validateScores(config('moderation.labels'), $moderation['scores'] ?? null);
        $this->validateScores($tags, $data['scores'] ?? null);

        return $data;
    }

    private function validateScores(array $labels, mixed $scores): void
    {
        if (! is_array($scores) || count($scores) !== count($labels)) {
            throw new \UnexpectedValueException('Missing or unexpected vision scores');
        }
        foreach ($labels as $label) {
            if (! is_string($label) || trim($label) === '') {
                throw new \UnexpectedValueException('Invalid vision label');
            }
            $score = $scores[$label] ?? null;
            if ((! is_float($score) && ! is_int($score)) || ! is_finite($score) || $score < 0 || $score > 1) {
                throw new \UnexpectedValueException('Invalid vision score');
            }
        }
    }
}
