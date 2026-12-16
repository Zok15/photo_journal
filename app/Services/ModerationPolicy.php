<?php

namespace App\Services;

use App\Models\Series;

class ModerationPolicy
{
    public static function version(): string
    {
        return hash('sha256', json_encode(config('moderation.thresholds'), JSON_THROW_ON_ERROR));
    }

    public function evaluate(array $scores): array
    {
        $thresholds = config('moderation.thresholds');
        if (! $thresholds) {
            throw new \UnexpectedValueException('Missing moderation rules');
        }
        $reasons = [];
        foreach ($thresholds as $label => $threshold) {
            if (! isset($scores[$label]) || ! is_numeric($threshold) || $threshold <= 0 || $threshold > 1) {
                throw new \UnexpectedValueException("Invalid moderation rule or missing score: $label");
            }
            if ($scores[$label] >= $threshold) {
                $reasons[] = $label;
            }
        }

        return [
            'status' => $reasons ? Series::MODERATION_REJECTED : Series::MODERATION_APPROVED,
            'reasons' => $reasons,
            'policy_version' => self::version(),
        ];
    }
}
