<?php

namespace App\Services;

use App\Models\Photo;
use App\Models\Series;
use App\Models\Tag;
use App\Support\SeriesResponseCache;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Сервис автоматической генерации и синхронизации тегов для фотографий/серий.
 *
 * Источники тегов:
 * - имя файла;
 * - EXIF;
 * - дата съёмки или загрузки;
 * - внешний vision-сервис.
 */
class PhotoAutoTagger
{
    public function __construct(private PhotoAnalysis $analysis)
    {
    }

    private const STOPWORDS = [
        'img', 'image', 'photo', 'picture', 'snapshot', 'scan', 'camera',
        'corporation',
        'copy', 'final', 'new', 'temp', 'test', 'edited', 'edit', 'small',
        'large', 'original', 'pxl', 'dsc', 'dscn', 'mvimg', 'picsart',
        'jpg', 'jpeg', 'png', 'webp', 'heic', 'raw',
        'foto', 'fota', 'fotka', 'kartinka', 'izobrazhenie', 'skrinshot',
        'bez', 'papki', 'novyj', 'novyi', 'proba', 'proverka', 'debug', 'demo', 'sample', 'example',
    ];

    private const LOW_VALUE_AUTO_TAGS = [
        'portrait', 'landscape', 'horizontal', 'vertical', 'square',
        'photo', 'image', 'picture', 'snapshot',
    ];

    private const COLOR_KEYWORDS = [
        'red' => ['red', 'scarlet', 'crimson', 'bordo', 'krasn'],
        'orange' => ['orange', 'amber', 'mandarin', 'oranzh'],
        'yellow' => ['yellow', 'gold', 'lemon', 'zhelt'],
        'green' => ['green', 'emerald', 'lime', 'olive', 'zelen'],
        'blue' => ['blue', 'azure', 'cyan', 'navy', 'sini', 'golub'],
        'purple' => ['purple', 'violet', 'lilac', 'fiolet'],
        'pink' => ['pink', 'magenta', 'fuchsia', 'rozov'],
        'white' => ['white', 'ivory', 'bel'],
        'black' => ['black', 'dark', 'chern'],
        'gray' => ['gray', 'grey', 'silver', 'ser'],
        'brown' => ['brown', 'choco', 'coffee', 'korichnev'],
    ];

    private const FLOWER_KEYWORDS = [
        'rose' => ['rose', 'roza'],
        'tulip' => ['tulip', 'tyulpan'],
        'lily' => ['lily', 'lilium', 'liliya'],
        'orchid' => ['orchid', 'orhideya'],
        'daisy' => ['daisy', 'romashka'],
        'sunflower' => ['sunflower', 'podsolnuh'],
        'dandelion' => ['dandelion', 'oduvanchik'],
        'peony' => ['peony', 'pion'],
        'crocus' => ['crocus'],
        'snowdrop' => ['snowdrop', 'podsnezhnik'],
    ];

    private const BIRD_KEYWORDS = [
        'bird' => ['bird', 'ptitsa', 'ptica'],
        'sparrow' => ['sparrow', 'vorobei'],
        'crow' => ['crow', 'vorona'],
        'raven' => ['raven', 'voron'],
        'pigeon' => ['pigeon', 'golub'],
        'seagull' => ['seagull', 'gull', 'chaika'],
        'swallow' => ['swallow', 'lastochka'],
        'owl' => ['owl', 'sova'],
        'eagle' => ['eagle', 'orel'],
        'duck' => ['duck', 'utka'],
        'swan' => ['swan', 'lebed'],
        'tit' => ['tit', 'sinica'],
        'woodpecker' => ['woodpecker', 'dyatel'],
    ];

    private const ANIMAL_KEYWORDS = [
        'animal' => [
            'animal', 'fauna', 'creature', 'beast',
            'dog', 'dogs', 'puppy', 'canine', 'sobaka', 'psina', 'pes', 'shchenok',
            'cat', 'cats', 'kitten', 'feline', 'koshka', 'kot', 'kotik', 'kotenok',
        ],
    ];

    private const SEASON_KEYWORDS = [
        'winter' => ['winter', 'zima'],
        'spring' => ['spring', 'vesna'],
        'summer' => ['summer', 'leto'],
        'autumn' => ['autumn', 'fall', 'osen'],
    ];

    public const MAX_TAGS = 20;
    private const COMPOUND_CANONICAL_MAP = [
        'greatcormorant' => 'greatCormorant',
        'commoncrane' => 'commonCrane',
        'sandhillcrane' => 'sandhillCrane',
        'greyheron' => 'greyHeron',
        'herringgull' => 'herringGull',
        'blackheadedgull' => 'blackHeadedGull',
        'housesparrow' => 'houseSparrow',
        'muteswan' => 'muteSwan',
        'waterlily' => 'waterLily',
    ];

    /** @return array{visual:array<string,float>, keywords:list<string>, metadata:list<string>} */
    public function candidates(Photo $photo, string $disk): array
    {
        $scores = config('vision.enabled') ? $this->analysis->analyze($photo, $disk)->visual_tags : [];
        $visual = [];
        foreach (array_slice(array_keys($scores), 0, max(1, (int) config('vision.max_tags', 8))) as $tag) {
            $name = $this->normalizeTag($tag);
            if (!$this->isModerationOnlyTag($name) && !$this->isRejectedAutoTag($name)) {
                $visual[$name] = (float) $scores[$tag];
            }
        }

        $tokens = $this->tokensFromText(pathinfo((string) $photo->original_name, PATHINFO_FILENAME));
        $keywords = [
            ...$this->semanticTagsFromTokens($tokens),
            ...array_intersect($tokens, ['bird', 'flower', 'macro', 'dog', 'cat', 'nature', 'sea', 'lake', 'forest', 'mountain', 'city']),
        ];
        $photo->loadMissing('metadata');
        $date = $photo->metadata?->taken_at ?? $photo->created_at;
        $metadata = $this->tagsFromPhotoMetadata($photo);
        if ($date !== null) {
            $metadata[] = $date->format('Y');
            $metadata[] = strtolower($date->format('F'));
        }

        return [
            'visual' => $visual,
            'keywords' => array_values(array_unique($keywords)),
            'metadata' => $this->normalizeAndDedupeTags($metadata)->values()->all(),
        ];
    }

    public function isRejectedAutoTag(string $tag): bool
    {
        $normalized = $this->normalizeTag($tag);
        if ($normalized === '') {
            return true;
        }

        if ($this->isRejectedNumericTag($normalized)) {
            return true;
        }

        if (in_array($normalized, self::STOPWORDS, true)) {
            return true;
        }

        if (in_array($normalized, self::LOW_VALUE_AUTO_TAGS, true)) {
            return true;
        }

        // Machine-like ids (img1234, dsc2494, pxl991122) have low retrieval value.
        if (preg_match('/^(img|dsc|dscn|pxl|mvimg|photo|image)\d+$/', $normalized) === 1) {
            return true;
        }

        if ($this->isLikelyGarbageAutoTag($normalized)) {
            return true;
        }

        return false;
    }

    private function isLikelyGarbageAutoTag(string $tag): bool
    {
        if (preg_match('/^(iso\d+|focal\d+mm|shutter(?:\d+over\d+|\d+s))$/', $tag) === 1) {
            return false;
        }

        $length = strlen($tag);

        // Two-char tags are usually noise from model outputs and hurt retrieval quality.
        if ($length < 3) {
            return true;
        }

        $lowered = strtolower($tag);
        if (str_contains($lowered, 'proverka') || str_contains($lowered, 'test')) {
            return true;
        }

        // Hash-like tags (hex blobs) are not user-meaningful.
        if ($length >= 12 && preg_match('/^[a-f0-9]+$/', $tag) === 1) {
            return true;
        }

        $hasLetter = preg_match('/[a-z]/', $tag) === 1;
        $hasDigit = preg_match('/\d/', $tag) === 1;

        // Mixed long alphanumeric tokens are typically generated garbage.
        if ($length >= 8 && $hasLetter && $hasDigit) {
            return true;
        }

        // Long runs of the same char are almost always garbage labels.
        if (preg_match('/(.)\1{4,}/', $tag) === 1) {
            return true;
        }

        // No-vowel long words are likely random consonant sequences.
        $vowelCount = preg_match_all('/[aeiouy]/', $tag);
        if ($length >= 8 && $vowelCount === 0) {
            return true;
        }

        // Very long consonant/digit stretches are low-value machine noise.
        if ($length >= 10 && preg_match('/[bcdfghjklmnpqrstvwxyz0-9]{6,}/', $tag) === 1 && $vowelCount <= 2) {
            return true;
        }

        return false;
    }

    /**
     * @param array<int, string> $tagNames
     */
    public function syncSeriesTags(Series $series, array $tagNames): void
    {
        $tagIds = $this->normalizeAndDedupeTags($tagNames)
            ->reject(fn (string $tag): bool => $this->isModerationOnlyTag($tag))
            ->take(self::MAX_TAGS)
            ->map(fn (string $name): int => $this->findOrCreateTagSafely($name)->id)
            ->values()
            ->all();

        $existingRows = DB::table('series_tag')
            ->where('series_id', $series->id)
            ->get(['tag_id', 'source', 'auto_position'])->keyBy('tag_id');

        $existingAutoIds = $existingRows
            ->filter(fn ($row): bool => (string) ($row->source ?? 'manual') === 'auto')
            ->map(fn ($row): int => (int) $row->tag_id)
            ->unique()
            ->values()
            ->all();

        $detached = array_values(array_diff($existingAutoIds, $tagIds));
        if ($detached !== []) {
            DB::table('series_tag')
                ->where('series_id', $series->id)
                ->where('source', 'auto')
                ->whereIn('tag_id', $detached)
                ->delete();
            $this->cleanupDetachedOrphanTags($detached);
        }

        $changes = [];
        foreach ($tagIds as $index => $id) {
            $row = $existingRows->get($id);
            if ($row && ($row->source !== 'auto' || (int) $row->auto_position === $index + 1)) {
                continue;
            }
            $changes[] = [
                'series_id' => $series->id, 'tag_id' => $id,
                'source' => 'auto', 'auto_position' => $index + 1,
            ];
        }

        if ($changes !== []) {
            DB::table('series_tag')->upsert($changes, ['series_id', 'tag_id'], ['auto_position']);
        }
        if ($changes !== [] || $detached !== []) {
            $this->touchSeriesForCache($series);
        }
    }

    /**
     * @param array<int, int|string> $tagIds
     */
    private function cleanupDetachedOrphanTags(array $tagIds): void
    {
        $ids = collect($tagIds)
            ->filter(fn ($id): bool => is_int($id) || (is_string($id) && ctype_digit($id)))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return;
        }

        Tag::query()
            ->whereKey($ids)
            ->doesntHave('series')
            ->doesntHave('photos')
            ->delete();
    }

    private function touchSeriesForCache(Series $series): void
    {
        // If-Modified-Since is second-precision. Bump timestamp by 1s to avoid false 304 in same second.
        $series->forceFill([
            'updated_at' => now()->addSecond(),
        ])->saveQuietly();
        DB::afterCommit(function () use ($series) {
            SeriesResponseCache::bumpUser((int) $series->user_id);
            SeriesResponseCache::bumpSeries((int) $series->id);
        });
    }

    private function isModerationOnlyTag(string $tag): bool
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9]+/i', '', trim($tag)) ?? '');
        if ($normalized === '') {
            return false;
        }

        return in_array($normalized, [
            'violence', 'blood', 'weapon', 'sex', 'explicitsex', 'nakedbody', 'genitals',
            'breast', 'breasts', 'nipples', 'nudity', 'nude', 'explicitnudity', 'topless',
            'femalebreast', 'selfharm', 'pornography', 'nsfw', 'sexualcontent', 'adultcontent', 'gore',
        ], true);
    }

    /**
     * @param array<int, mixed> $all
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function normalizeAndDedupeTags(array $all): \Illuminate\Support\Collection
    {
        return collect($all)
            ->filter(fn ($value): bool => is_string($value) && $value !== '')
            ->map(fn (string $value): string => $this->normalizeTag($value))
            ->filter()
            ->filter(fn (string $value): bool => !$this->isRejectedAutoTag($value))
            ->unique();
    }

    /**
     * @return array<int, string>
     */
    private function tokensFromText(string $value): array
    {
        $parts = preg_split('/[^\p{L}\p{N}]+/u', Str::lower($value)) ?: [];

        return collect($parts)
            ->filter(fn ($part): bool => is_string($part) && $part !== '')
            ->map(function (string $part): string {
                $token = Str::of($part)
                    ->transliterate()
                    ->lower()
                    ->replaceMatches('/[^a-z0-9]+/', '')
                    ->value();

                $token = trim($token);

                // Camera-style suffixes (bird4, img12) are noisy as tags.
                if (preg_match('/^([a-z]{2,})\d+$/', $token, $matches) === 1) {
                    return $matches[1];
                }

                return $token;
            })
            ->filter(fn (string $part): bool => strlen($part) >= 2)
            ->filter(fn (string $part): bool => !in_array($part, self::STOPWORDS, true))
            ->values()
            ->all();
    }

    private function tagsFromPhotoMetadata(Photo $photo): array
    {
        $photo->loadMissing('metadata');
        $metadata = $photo->metadata;
        if ($metadata === null) {
            return [];
        }

        $tags = [];

        $cameraModel = trim((string) ($metadata->camera_model ?? ''));
        if ($cameraModel !== '') {
            $tags = [...$tags, ...$this->tokensFromText($cameraModel)];
        }

        $iso = (int) ($metadata->iso ?? 0);
        if ($iso > 0) {
            $tags[] = $this->isoStepTag($iso);
        }

        $focalLength = (float) ($metadata->focal_length_mm ?? 0);
        if ($focalLength > 0) {
            $tags[] = $this->focalRoundedTag($focalLength);
        }

        $exposureSeconds = $this->parseExposureSeconds((string) ($metadata->exposure_time ?? ''));
        if ($exposureSeconds !== null) {
            $tags[] = $this->exposureTag($exposureSeconds);
        }

        return $tags;
    }

    private function isoStepTag(int $iso): string
    {
        if ($iso <= 200) {
            return 'isoLow';
        }

        if ($iso <= 800) {
            return 'isoMedium';
        }

        if ($iso <= 1600) {
            return 'isoHigh';
        }

        return 'isoVeryHigh';
    }

    private function focalRoundedTag(float $focalLengthMm): string
    {
        if ($focalLengthMm < 35) {
            return 'focalWide';
        }

        if ($focalLengthMm < 70) {
            return 'focalStandard';
        }

        if ($focalLengthMm < 135) {
            return 'focalPortrait';
        }

        if ($focalLengthMm < 300) {
            return 'focalTelephoto';
        }

        return 'focalSuperTelephoto';
    }

    private function exposureTag(float $seconds): string
    {
        if ($seconds <= (1 / 500)) {
            return 'shutterVeryFast';
        }

        if ($seconds <= (1 / 125)) {
            return 'shutterFast';
        }

        if ($seconds <= (1 / 30)) {
            return 'shutterHandheld';
        }

        if ($seconds < 1) {
            return 'shutterSlow';
        }

        return 'shutterLongExposure';
    }

    private function parseExposureSeconds(string $raw): ?float
    {
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d+(?:\.\d+)?)\s*\/\s*(\d+(?:\.\d+)?)$/', $value, $matches) === 1) {
            $numerator = (float) $matches[1];
            $denominator = (float) $matches[2];
            if ($denominator <= 0.0) {
                return null;
            }

            return $numerator / $denominator;
        }

        if (!is_numeric($value)) {
            return null;
        }

        $seconds = (float) $value;
        return $seconds > 0 ? $seconds : null;
    }

    private function normalizeTag(string $tag): string
    {
        $collapsed = Str::of($tag)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->value();

        if ($collapsed !== '' && isset(self::COMPOUND_CANONICAL_MAP[$collapsed])) {
            return self::COMPOUND_CANONICAL_MAP[$collapsed];
        }

        $ascii = Str::of($tag)
            ->ascii()
            ->replaceMatches('/([a-z0-9])([A-Z])/', '$1 $2')
            ->value();

        $parts = preg_split('/[^A-Za-z0-9]+/', $ascii) ?: [];
        $parts = array_values(array_filter($parts, fn ($part): bool => is_string($part) && $part !== ''));
        $parts = array_map('strtolower', $parts);

        if ($parts === []) {
            return '';
        }

        $head = $parts[0];
        $tail = array_map(
            fn (string $part): string => ucfirst($part),
            array_slice($parts, 1)
        );

        $normalized = $head.implode('', $tail);

        return strlen($normalized) >= 2 ? $normalized : '';
    }

    private function isRejectedNumericTag(string $tag): bool
    {
        if (preg_match('/^\d+$/', $tag) !== 1) {
            return false;
        }

        return !$this->isMeaningfulNumericTag($tag);
    }

    private function isMeaningfulNumericTag(string $tag): bool
    {
        if (preg_match('/^\d{4}$/', $tag) !== 1) {
            return false;
        }

        return (int) $tag >= 1900 && (int) $tag <= now()->year;
    }

    /**
     * @param array<int, string> $tokens
     * @return array<int, string>
     */
    private function semanticTagsFromTokens(array $tokens): array
    {
        $tags = [];

        $colorTags = $this->mapKeywords($tokens, self::COLOR_KEYWORDS);
        $flowerTags = $this->mapKeywords($tokens, self::FLOWER_KEYWORDS);
        $birdTags = $this->mapKeywords($tokens, self::BIRD_KEYWORDS);
        $animalTags = $this->mapKeywords($tokens, self::ANIMAL_KEYWORDS);
        $seasonTags = $this->mapKeywords($tokens, self::SEASON_KEYWORDS);

        $tags = [...$tags, ...$colorTags, ...$flowerTags, ...$birdTags, ...$animalTags, ...$seasonTags];

        if ($flowerTags !== []) {
            $tags[] = 'flower';
        }

        if ($birdTags !== []) {
            $tags[] = 'bird';
        }

        if ($animalTags !== []) {
            $tags[] = 'animal';
        }

        return array_values(array_unique($tags));
    }

    /**
     * @param array<int, string> $tokens
     * @param array<string, array<int, string>> $map
     * @return array<int, string>
     */
    private function mapKeywords(array $tokens, array $map): array
    {
        $lookup = array_flip($tokens);
        $matched = [];

        foreach ($map as $tag => $keywords) {
            foreach ($keywords as $keyword) {
                if (isset($lookup[$keyword])) {
                    $matched[] = $tag;
                    break;
                }
            }
        }

        return $matched;
    }

    private function findOrCreateTagSafely(string $name): Tag
    {
        try {
            $tag = Tag::firstOrCreate(['name' => $name]);

            // MySQL collations are often case-insensitive; normalize existing rows to canonical case.
            if ($tag->name !== $name) {
                $tag->name = $name;
                $tag->save();
                $tag->refresh();
            }

            return $tag;
        } catch (QueryException $e) {
            $sqlState = $e->errorInfo[0] ?? null;

            if ($sqlState === '23000') {
                $existing = Tag::query()->where('name', $name)->first();
                if ($existing !== null) {
                    if ($existing->name !== $name) {
                        $existing->name = $name;
                        $existing->save();
                        $existing->refresh();
                    }
                    return $existing;
                }
            }

            throw $e;
        }
    }
}
