<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhotoModeration extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'scores' => 'array',
        'visual_tags' => 'array',
        'reasons' => 'array',
        'moderated_at' => 'datetime',
    ];

    public function review(bool $canReview): array
    {
        $result = ['status' => $this->decision(), 'reasons' => $this->blockingReasons()];
        if ($canReview) {
            $result += [
                'automatic_status' => $this->status,
                'automatic_reasons' => $this->reasons,
                'manual_status' => $this->manual_status,
                'model' => $this->model,
                'version' => $this->model_version,
                'scores' => $this->scores,
            ];
        }

        return $result;
    }

    public function decision(): string
    {
        return $this->manual_status ?? $this->status;
    }

    public function blockingReasons(): array
    {
        if ($this->decision() !== Series::MODERATION_REJECTED) {
            return [];
        }

        return $this->manual_status ? ['manual'] : $this->reasons;
    }
}
